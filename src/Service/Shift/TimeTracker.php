<?php

namespace AppBundle\Service\Shift;

use AppBundle\Entity\DutySession;
use AppBundle\Entity\Shift;
use AppBundle\Entity\ShiftAssignment;
use AppBundle\Entity\ShiftTimeAdjustment;
use AppBundle\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Carbon\Carbon;

/**
 * Compares planned shift assignments with the couriers' duty sessions
 * (clock-in/clock-out from the app).
 *
 * Duty sessions belong to the user, not to a shift: each session is given to
 * the assignment of the same user it overlaps most (within a tolerance window
 * around the planned shift), so early clock-ins and split shifts work. One
 * assignment can collect several sessions (e.g. off duty during lunch): the
 * gaps between them count as break.
 */
class TimeTracker
{
    /**
     * How far before/after a planned shift a duty session can still be matched to it.
     */
    public const MATCH_TOLERANCE_MINUTES = 180;

    public const STATUS_UPCOMING = 'upcoming';
    public const STATUS_MISSING = 'missing';
    public const STATUS_OPEN = 'open';
    public const STATUS_PENDING = 'pending';
    public const STATUS_REPORTED = 'reported';
    public const STATUS_VALIDATED = 'validated';

    public function __construct(
        private readonly EntityManagerInterface $entityManager)
    {}

    /**
     * Entries for every assignment of the shifts starting in [start, end).
     *
     * @return array<int, array<string, mixed>>
     */
    public function entriesBetween(\DateTimeInterface $start, \DateTimeInterface $end, ?User $user = null): array
    {
        $assignments = $this->findAssignments($start, $end, $user);

        $users = [];
        foreach ($assignments as $assignment) {
            $users[$assignment->getUser()->getId()] = $assignment->getUser();
        }

        $tolerance = new \DateInterval(sprintf('PT%dM', self::MATCH_TOLERANCE_MINUTES));
        $sessions = $this->entityManager->getRepository(DutySession::class)->findOverlappingRange(
            \DateTime::createFromInterface($start)->sub($tolerance),
            \DateTime::createFromInterface($end)->add($tolerance),
            array_values($users)
        );

        return array_map(
            fn (array $entry) => $this->normalize($entry),
            self::match($assignments, $sessions, $this->now())
        );
    }

    /**
     * A user's own duty sessions (clock-in/out) overlapping [start, end), most
     * recent first, each with the shift it counts against (null when none).
     *
     * @return array<int, array{startedAt: ?string, endedAt: ?string, workedMinutes: int, shift: ?Shift}>
     */
    public function sessionsFor(User $user, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $sessions = $this->entityManager->getRepository(DutySession::class)
            ->findOverlappingRange($start, $end, [$user]);

        if (count($sessions) === 0) {
            return [];
        }

        // Same matching as the timesheet, so both screens agree on which
        // shift a session belongs to
        $tolerance = new \DateInterval(sprintf('PT%dM', self::MATCH_TOLERANCE_MINUTES));
        $assignments = $this->findAssignments(
            \DateTime::createFromInterface($start)->sub($tolerance),
            \DateTime::createFromInterface($end)->add($tolerance),
            $user
        );

        $now = $this->now();

        $shiftBySession = [];
        foreach (self::match($assignments, $sessions, $now) as $entry) {
            foreach ($entry['sessions'] as $session) {
                $shiftBySession[spl_object_id($session)] = $entry['assignmentObject']->getShift();
            }
        }

        $rows = array_map(fn (DutySession $session) => [
            'startedAt' => self::format($session->getStartedAt()),
            'endedAt' => self::format($session->getEndedAt()),
            'workedMinutes' => self::minutesBetween($session->getStartedAt(), $session->getEndedAt() ?? $now),
            'shift' => $shiftBySession[spl_object_id($session)] ?? null,
        ], $sessions);

        return array_reverse($rows);
    }

    /**
     * The normalized entry for a single assignment.
     */
    public function entryFor(ShiftAssignment $assignment): array
    {
        return $this->normalize($this->rawEntryFor($assignment));
    }

    /**
     * The assignment a currently open duty session is counted against, if any.
     */
    public function currentAssignment(User $user, DutySession $session): ?ShiftAssignment
    {
        $now = $this->now();
        $tolerance = sprintf('%d minutes', self::MATCH_TOLERANCE_MINUTES);

        $assignments = $this->findAssignments(
            (clone $session->getStartedAt())->modify("-$tolerance")->modify('-1 day'),
            (clone $now)->modify("+$tolerance"),
            $user
        );

        foreach (self::match($assignments, [$session], $now) as $entry) {
            if (in_array($session, $entry['sessions'], true)) {
                return $entry['assignmentObject'];
            }
        }

        return null;
    }

    /**
     * Pure matching + computation, unit-tested.
     *
     * @param ShiftAssignment[] $assignments
     * @param DutySession[] $sessions
     *
     * @return array<int, array<string, mixed>> raw entries (DateTime objects, `sessions` and `assignmentObject` keys)
     */
    public static function match(array $assignments, array $sessions, \DateTimeInterface $now): array
    {
        $now = \DateTime::createFromInterface($now);
        $tolerance = self::MATCH_TOLERANCE_MINUTES * 60;

        $byAssignment = [];
        foreach ($assignments as $i => $assignment) {
            $byAssignment[$i] = [];
        }

        foreach ($sessions as $session) {
            $sStart = $session->getStartedAt()->getTimestamp();
            $sEnd = ($session->getEndedAt() ?? $now)->getTimestamp();

            $best = null;
            $bestOverlap = -1;
            $bestDistance = PHP_INT_MAX;

            foreach ($assignments as $i => $assignment) {
                if ($assignment->getUser() !== $session->getUser()) {
                    continue;
                }

                $shift = $assignment->getShift();
                $pStart = $shift->getStartsAt()->getTimestamp();
                $pEnd = $shift->getEndsAt()->getTimestamp();

                // Must overlap the tolerance window around the planned shift
                if ($sStart >= $pEnd + $tolerance || $sEnd <= $pStart - $tolerance) {
                    continue;
                }

                $overlap = max(0, min($sEnd, $pEnd) - max($sStart, $pStart));
                $distance = abs($sStart - $pStart);

                if ($overlap > $bestOverlap || ($overlap === $bestOverlap && $distance < $bestDistance)) {
                    $best = $i;
                    $bestOverlap = $overlap;
                    $bestDistance = $distance;
                }
            }

            if (null !== $best) {
                $byAssignment[$best][] = $session;
            }
        }

        $entries = [];
        foreach ($assignments as $i => $assignment) {
            $entries[] = self::compute($assignment, $byAssignment[$i], $now);
        }

        return $entries;
    }

    /**
     * @param DutySession[] $sessions
     */
    private static function compute(ShiftAssignment $assignment, array $sessions, \DateTime $now): array
    {
        $shift = $assignment->getShift();
        $adjustment = $assignment->getAdjustment();

        usort($sessions, fn (DutySession $a, DutySession $b) => $a->getStartedAt() <=> $b->getStartedAt());

        $clockIn = null;
        $clockOut = null;
        $open = false;
        $workedSeconds = 0;

        foreach ($sessions as $session) {
            $start = $session->getStartedAt();
            $end = $session->getEndedAt();

            if (null === $clockIn || $start < $clockIn) {
                $clockIn = $start;
            }

            if (null === $end) {
                $open = true;
            } elseif (null === $clockOut || $end > $clockOut) {
                $clockOut = $end;
            }

            $workedSeconds += max(0, ($end ?? $now)->getTimestamp() - $start->getTimestamp());
        }

        if ($open) {
            $clockOut = null;
        }

        $workedMinutes = intdiv($workedSeconds, 60);

        // Time spent off duty between clock-in and clock-out
        $gapMinutes = 0;
        if (null !== $clockIn && null !== $clockOut) {
            $gapMinutes = max(0, intdiv($clockOut->getTimestamp() - $clockIn->getTimestamp(), 60) - $workedMinutes);
        }

        $status = match (true) {
            null !== $adjustment && $adjustment->isValidated() => self::STATUS_VALIDATED,
            $open => self::STATUS_OPEN,
            count($sessions) > 0 => self::STATUS_PENDING,
            null !== $adjustment => self::STATUS_REPORTED,
            $shift->getStartsAt() > $now => self::STATUS_UPCOMING,
            default => self::STATUS_MISSING,
        };

        return [
            'assignmentObject' => $assignment,
            'sessions' => $sessions,
            'clockIn' => $clockIn,
            'clockOut' => $clockOut,
            'startDeltaMinutes' => null !== $clockIn ? self::minutesBetween($shift->getStartsAt(), $clockIn) : null,
            'endDeltaMinutes' => null !== $clockOut ? self::minutesBetween($shift->getEndsAt(), $clockOut) : null,
            'workedMinutes' => $workedMinutes,
            'plannedMinutes' => max(0, self::minutesBetween($shift->getStartsAt(), $shift->getEndsAt()) - $shift->getBreakMinutes()),
            'gapMinutes' => $gapMinutes,
            'status' => $status,
        ];
    }

    /**
     * Default values written to the adjustment when a dispatcher validates the
     * clock times without editing them: clock-in → clock-out, minus the time
     * off duty or the planned break, whichever is longer.
     *
     * @return array{startsAt: ?\DateTime, endsAt: ?\DateTime, breakMinutes: int}
     */
    public static function suggestedTimes(array $rawEntry): array
    {
        $shift = $rawEntry['assignmentObject']->getShift();

        return [
            'startsAt' => self::floorToMinute($rawEntry['clockIn']),
            'endsAt' => self::floorToMinute($rawEntry['clockOut']),
            'breakMinutes' => max($rawEntry['gapMinutes'], $shift->getBreakMinutes()),
        ];
    }

    /**
     * Raw entry (with DateTime objects) for one assignment, used by the validate processor.
     */
    public function rawEntryFor(ShiftAssignment $assignment): array
    {
        $shift = $assignment->getShift();
        $tolerance = new \DateInterval(sprintf('PT%dM', self::MATCH_TOLERANCE_MINUTES));

        // Consider the user's neighbouring assignments too, so a session is
        // matched exactly like in the listing
        $assignments = $this->findAssignments(
            (clone $shift->getStartsAt())->sub($tolerance)->modify('-1 day'),
            (clone $shift->getEndsAt())->add($tolerance)->modify('+1 day'),
            $assignment->getUser()
        );
        if (!in_array($assignment, $assignments, true)) {
            $assignments[] = $assignment;
        }

        $sessions = $this->entityManager->getRepository(DutySession::class)->findOverlappingRange(
            (clone $shift->getStartsAt())->sub($tolerance)->modify('-1 day'),
            (clone $shift->getEndsAt())->add($tolerance)->modify('+1 day'),
            [$assignment->getUser()]
        );

        foreach (self::match($assignments, $sessions, $this->now()) as $entry) {
            if ($entry['assignmentObject'] === $assignment) {
                return $entry;
            }
        }

        return self::match([$assignment], [], $this->now())[0];
    }

    /**
     * Plain-array version of an entry, safe to serialize.
     */
    public function normalize(array $entry): array
    {
        /** @var ShiftAssignment $assignment */
        $assignment = $entry['assignmentObject'];
        /** @var Shift $shift */
        $shift = $assignment->getShift();
        /** @var User $user */
        $user = $assignment->getUser();
        $adjustment = $assignment->getAdjustment();

        return [
            'assignment' => $assignment->getId(),
            'shift' => sprintf('/api/shifts/%d', $shift->getId()),
            'activity' => $shift->getActivity(),
            'username' => $user->getUsername(),
            'fullName' => $user->getFullName(),
            'plannedStartsAt' => self::format($shift->getStartsAt()),
            'plannedEndsAt' => self::format($shift->getEndsAt()),
            'plannedBreakMinutes' => $shift->getBreakMinutes(),
            'plannedMinutes' => $entry['plannedMinutes'],
            'clockIn' => self::format($entry['clockIn']),
            'clockOut' => self::format($entry['clockOut']),
            'startDeltaMinutes' => $entry['startDeltaMinutes'],
            'endDeltaMinutes' => $entry['endDeltaMinutes'],
            'workedMinutes' => $entry['workedMinutes'],
            'gapMinutes' => $entry['gapMinutes'],
            'sessions' => array_map(fn (DutySession $s) => [
                'startedAt' => self::format($s->getStartedAt()),
                'endedAt' => self::format($s->getEndedAt()),
            ], $entry['sessions']),
            'status' => $entry['status'],
            'adjustment' => null === $adjustment ? null : self::normalizeAdjustment($adjustment),
        ];
    }

    private static function normalizeAdjustment(ShiftTimeAdjustment $adjustment): array
    {
        return [
            'startsAt' => self::format($adjustment->getStartsAt()),
            'endsAt' => self::format($adjustment->getEndsAt()),
            'breakMinutes' => $adjustment->getBreakMinutes(),
            'comment' => $adjustment->getComment(),
            'source' => $adjustment->getSource(),
            'validatedAt' => self::format($adjustment->getValidatedAt()),
            'validatedBy' => $adjustment->getValidatedBy()?->getUserIdentifier(),
        ];
    }

    /**
     * @return ShiftAssignment[]
     */
    private function findAssignments(\DateTimeInterface $start, \DateTimeInterface $end, ?User $user): array
    {
        $qb = $this->entityManager->getRepository(ShiftAssignment::class)->createQueryBuilder('a')
            ->innerJoin('a.shift', 's')
            ->innerJoin('a.user', 'u')
            ->leftJoin('a.adjustment', 'adj')
            ->addSelect('s', 'u', 'adj')
            ->andWhere('s.startsAt >= :start')
            ->andWhere('s.startsAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('s.startsAt', 'ASC')
            ->addOrderBy('u.username', 'ASC');

        if (null !== $user) {
            $qb->andWhere('a.user = :user')->setParameter('user', $user);
        }

        return $qb->getQuery()->getResult();
    }

    private function now(): \DateTime
    {
        return Carbon::now()->toDateTime();
    }

    private static function minutesBetween(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }

    private static function floorToMinute(?\DateTimeInterface $date): ?\DateTime
    {
        if (null === $date) {
            return null;
        }

        $floored = \DateTime::createFromInterface($date);
        $floored->setTime((int) $floored->format('H'), (int) $floored->format('i'), 0);

        return $floored;
    }

    private static function format(?\DateTimeInterface $date): ?string
    {
        return $date?->format(\DateTimeInterface::ATOM);
    }
}
