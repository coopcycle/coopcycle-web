<?php

namespace AppBundle\Service;

use AppBundle\Entity\HolidayRequestRepository;
use AppBundle\Entity\SchedulePublication;
use AppBundle\Entity\Shift;
use AppBundle\Entity\ShiftActivity;
use AppBundle\Entity\ShiftActivityRepository;
use AppBundle\Entity\ShiftAssignment;
use AppBundle\Entity\ShiftTemplate;
use AppBundle\Entity\ShiftTemplateShift;
use AppBundle\Entity\TaskList;
use AppBundle\Message\PushNotification;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ShiftManager
{
    private array $ensuredTaskLists = [];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
        private TranslatorInterface $translator,
        private LoggerInterface $logger)
    {
    }

    /**
     * Synchronizes the assignments of a shift with the given list of users.
     *
     * @param UserInterface[] $users
     * @return UserInterface[] the newly assigned users
     */
    public function syncAssignments(Shift $shift, array $users): array
    {
        $added = [];

        foreach ($shift->getAssignments() as $assignment) {
            if (!in_array($assignment->getUser(), $users, true)) {
                $shift->removeAssignment($assignment);
            }
        }

        foreach ($users as $user) {
            if (!$shift->isAssigned($user)) {
                $assignment = new ShiftAssignment();
                $assignment->setUser($user);
                $shift->addAssignment($assignment);
                $added[] = $user;
            }
        }

        return $added;
    }

    /**
     * Makes sure a courier assigned to a shift shows up in the dispatch,
     * by creating an empty TaskList for the day of the shift.
     *
     * Users without the ROLE_COURIER role are skipped.
     *
     * @return TaskList|null the TaskList if one was created, null if one
     *                       already existed or the user isn't a courier
     */
    public function addToDispatch(UserInterface $user, \DateTimeInterface $date): ?TaskList
    {
        if (!in_array('ROLE_COURIER', $user->getRoles(), true)) {
            return null;
        }

        $day = new \DateTime($date->format('Y-m-d'));
        $key = sprintf('%s|%s', $user->getUserIdentifier(), $day->format('Y-m-d'));

        // TaskLists persisted in this request are not visible
        // to findOneBy() until the next flush
        if (isset($this->ensuredTaskLists[$key])) {
            return null;
        }
        $this->ensuredTaskLists[$key] = true;

        $taskList = $this->entityManager
            ->getRepository(TaskList::class)
            ->findOneBy(['courier' => $user, 'date' => $day]);

        if (null !== $taskList) {
            return null;
        }

        $taskList = new TaskList();
        $taskList->setCourier($user);
        $taskList->setDate($day);
        $this->entityManager->persist($taskList);

        return $taskList;
    }

    /**
     * Adds every courier assigned to a shift starting on the given day to the
     * dispatch, by creating an empty TaskList for them. Called when the
     * dispatch dashboard is opened for that day, so the planned couriers are
     * already there, the same way orders are generated from recurrence rules.
     *
     * Only shifts whose activity is configured to be added to the dispatch
     * (see ShiftActivity::$addToDispatch) are considered — by default, only
     * the shipped "delivery" activity. Couriers with an approved absence
     * (holiday or sick leave) on that day are skipped.
     *
     * @return TaskList[] the TaskLists newly created
     */
    public function addDayToDispatch(\DateTimeImmutable $date): array
    {
        $start = $date->setTime(0, 0);
        $end = $start->modify('+1 day');

        /** @var ShiftActivityRepository $activityRepository */
        $activityRepository = $this->entityManager->getRepository(ShiftActivity::class);
        $dispatchActivitySlugs = $activityRepository->findSlugsAddedToDispatch();

        if (empty($dispatchActivitySlugs)) {
            return [];
        }

        /** @var HolidayRequestRepository $holidayRequestRepository */
        $holidayRequestRepository = $this->entityManager->getRepository(\AppBundle\Entity\HolidayRequest::class);

        $shifts = $this->entityManager->getRepository(Shift::class)->findOverlappingRange($start, $end);

        $created = [];
        foreach ($shifts as $shift) {
            if (!in_array($shift->getActivity(), $dispatchActivitySlugs, true)) {
                continue;
            }
            // A shift that started the day before belongs to that day's dispatch
            if ($shift->getStartsAt()->format('Y-m-d') !== $start->format('Y-m-d')) {
                continue;
            }
            foreach ($shift->getAssignedUsers() as $user) {
                if ($holidayRequestRepository->hasApprovedHolidayOnDate($user, $start)) {
                    continue;
                }
                if ($taskList = $this->addToDispatch($user, $shift->getStartsAt())) {
                    $created[] = $taskList;
                }
            }
        }

        if (count($created) > 0) {
            $this->entityManager->flush();
        }

        return $created;
    }

    /**
     * Copies all the shifts of the source week to the target week, including assignments,
     * skipping users having an approved holiday on the target day.
     *
     * @return Shift[] the newly created shifts
     */
    public function copyWeek(\DateTimeImmutable $sourceMonday, \DateTimeImmutable $targetMonday): array
    {
        $shiftRepository = $this->entityManager->getRepository(Shift::class);
        /** @var HolidayRequestRepository $holidayRequestRepository */
        $holidayRequestRepository = $this->entityManager->getRepository(\AppBundle\Entity\HolidayRequest::class);

        $sourceStart = $sourceMonday->setTime(0, 0);
        $sourceEnd = $sourceStart->modify('+7 days');

        $interval = $sourceMonday->setTime(0, 0)->diff($targetMonday->setTime(0, 0));

        $copies = [];
        $assignedUsers = [];

        foreach ($shiftRepository->findOverlappingRange($sourceStart, $sourceEnd) as $shift) {

            $copy = new Shift();
            $copy->setActivity($shift->getActivity());
            $copy->setSlots($shift->getSlots());
            $copy->setStartsAt((clone $shift->getStartsAt())->add($interval));
            $copy->setEndsAt((clone $shift->getEndsAt())->add($interval));
            $copy->setCreatedBy($shift->getCreatedBy());

            foreach ($shift->getAssignedUsers() as $user) {

                if ($holidayRequestRepository->hasApprovedHolidayOnDate($user, $copy->getStartsAt())
                ||  $holidayRequestRepository->hasApprovedHolidayOnDate($user, $copy->getEndsAt())) {
                    continue;
                }

                $assignment = new ShiftAssignment();
                $assignment->setUser($user);
                $copy->addAssignment($assignment);

                $assignedUsers[$user->getUsername()] = $user;
            }

            $this->entityManager->persist($copy);
            $copies[] = $copy;
        }

        $this->entityManager->flush();

        // On a draft week, couriers are notified when the week gets published
        if (count($assignedUsers) > 0 && $this->isWeekPublished($targetMonday)) {
            $this->notify(
                $this->translator->trans('notifications.shifts.week_assigned', [
                    '%date%' => $targetMonday->format('Y-m-d'),
                ]),
                array_values($assignedUsers)
            );
        }

        return $copies;
    }

    /**
     * Snapshots every shift overlapping the given week into a new, reusable
     * ShiftTemplate: one line per shift, expressed as (day of week, time of
     * day) so it can later be applied to any week (see applyTemplate()).
     * Assignees are always captured when present — whether they're actually
     * used is decided per-application, not at save time.
     */
    public function createTemplateFromWeek(string $name, \DateTimeImmutable $weekMonday, UserInterface $createdBy): ShiftTemplate
    {
        $start = $weekMonday->setTime(0, 0);
        $end = $start->modify('+7 days');

        $shiftRepository = $this->entityManager->getRepository(Shift::class);

        $template = new ShiftTemplate();
        $template->setName($name);
        $template->setCreatedBy($createdBy);

        foreach ($shiftRepository->findOverlappingRange($start, $end) as $shift) {
            $line = new ShiftTemplateShift();
            $line->setActivity($shift->getActivity());
            $line->setDayOfWeek((int) $shift->getStartsAt()->format('N'));
            $line->setStartTime(clone $shift->getStartsAt());
            $line->setEndTime(clone $shift->getEndsAt());
            $line->setSlots($shift->getSlots());
            $line->setBreakMinutes($shift->getBreakMinutes());
            $line->setComment($shift->getComment());

            foreach ($shift->getRequiredSkills() as $skill) {
                $line->addRequiredSkill($skill);
            }

            foreach ($shift->getAssignedUsers() as $user) {
                $line->addAssignedUser($user);
            }

            $template->addShift($line);
        }

        $this->entityManager->persist($template);
        $this->entityManager->flush();

        return $template;
    }

    /**
     * Creates real shifts in the target week from a ShiftTemplate's lines.
     * Like copyWeek(), skips assignees who have an approved holiday on the
     * target day (only relevant when $includeAssignees is true).
     *
     * @return Shift[] the newly created shifts
     */
    public function applyTemplate(ShiftTemplate $template, \DateTimeImmutable $targetMonday, bool $includeAssignees): array
    {
        /** @var HolidayRequestRepository $holidayRequestRepository */
        $holidayRequestRepository = $this->entityManager->getRepository(\AppBundle\Entity\HolidayRequest::class);

        $created = [];
        $assignedUsers = [];

        foreach ($template->getShifts() as $line) {
            $date = $targetMonday->modify(sprintf('+%d days', $line->getDayOfWeek() - 1));

            $shift = new Shift();
            $shift->setActivity($line->getActivity());
            $shift->setSlots($line->getSlots());
            $shift->setBreakMinutes($line->getBreakMinutes());
            $shift->setComment($line->getComment());
            $shift->setStartsAt(\DateTime::createFromImmutable($date)->setTime(
                (int) $line->getStartTime()->format('H'),
                (int) $line->getStartTime()->format('i')
            ));
            $shift->setEndsAt(\DateTime::createFromImmutable($date)->setTime(
                (int) $line->getEndTime()->format('H'),
                (int) $line->getEndTime()->format('i')
            ));

            foreach ($line->getRequiredSkills() as $skill) {
                $shift->addRequiredSkill($skill);
            }

            if ($includeAssignees) {
                foreach ($line->getAssignedUsers() as $user) {

                    if ($holidayRequestRepository->hasApprovedHolidayOnDate($user, $shift->getStartsAt())
                    ||  $holidayRequestRepository->hasApprovedHolidayOnDate($user, $shift->getEndsAt())) {
                        continue;
                    }

                    $assignment = new ShiftAssignment();
                    $assignment->setUser($user);
                    $shift->addAssignment($assignment);

                    $assignedUsers[$user->getUsername()] = $user;
                }
            }

            $this->entityManager->persist($shift);
            $created[] = $shift;
        }

        $this->entityManager->flush();

        // On a draft week, couriers are notified when the week gets published
        if (count($assignedUsers) > 0 && $this->isWeekPublished($targetMonday)) {
            $this->notify(
                $this->translator->trans('notifications.shifts.week_assigned', [
                    '%date%' => $targetMonday->format('Y-m-d'),
                ]),
                array_values($assignedUsers)
            );
        }

        return $created;
    }

    /**
     * Deletes every shift overlapping the given week. Only meant to be
     * called on a non-published week — the caller (ShiftWeekClearProcessor)
     * enforces that.
     *
     * @return int the number of shifts deleted
     */
    public function clearWeek(\DateTimeImmutable $weekMonday): int
    {
        $start = $weekMonday->setTime(0, 0);
        $end = $start->modify('+7 days');

        $shifts = $this->entityManager->getRepository(Shift::class)->findOverlappingRange($start, $end);

        foreach ($shifts as $shift) {
            $this->entityManager->remove($shift);
        }

        $this->entityManager->flush();

        return count($shifts);
    }

    public function isWeekPublished(\DateTimeInterface $date): bool
    {
        return $this->entityManager->getRepository(SchedulePublication::class)->isWeekPublished($date);
    }

    /**
     * @param UserInterface[] $users
     */
    public function notify(string $message, array $users, array $data = []): void
    {
        if (count($users) === 0) {
            return;
        }

        if (!RemotePushNotificationManager::isEnabled()) {
            return;
        }

        try {
            $this->messageBus->dispatch(
                new PushNotification($message, "", $users, $data)
            );
        } catch (\Exception $e) {
            $this->logger->error(sprintf('Could not send shift push notification: %s', $e->getMessage()));
        }
    }

    /**
     * Notifies every courier with at least one shift assignment in the given
     * week that the schedule has been published (see SchedulePublisher).
     * Distinct from `notifications.shifts.week_assigned` (fired when shifts
     * are bulk-created/assigned via copyWeek()/applyTemplate()) — this one
     * fires once per publish, for the full set of already-assigned couriers,
     * not just newly-assigned ones.
     */
    public function notifyScheduleWeekPublished(\DateTimeImmutable $weekStart): void
    {
        $start = $weekStart->setTime(0, 0);
        $end = $start->modify('+7 days');

        $shifts = $this->entityManager->getRepository(Shift::class)->findOverlappingRange($start, $end);

        $users = [];
        foreach ($shifts as $shift) {
            foreach ($shift->getAssignedUsers() as $user) {
                $users[$user->getUsername()] = $user;
            }
        }

        if (count($users) === 0) {
            return;
        }

        $this->notify(
            $this->translator->trans('notifications.shifts.schedule_published', [
                '%date%' => $weekStart->format('Y-m-d'),
            ]),
            array_values($users),
            [
                'event' => [
                    'name' => 'schedule:published',
                    'data' => ['weekStart' => $weekStart->format('Y-m-d')],
                ],
            ]
        );
    }
}
