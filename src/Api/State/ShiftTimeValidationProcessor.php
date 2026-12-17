<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\ShiftTimeValidationInput;
use AppBundle\Api\Resource\ShiftTimeTracking;
use AppBundle\Entity\ShiftAssignment;
use AppBundle\Entity\ShiftTimeAdjustment;
use AppBundle\Service\Shift\TimeTracker;
use AppBundle\Service\Shift\TimeTrackingConfig;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Validates one or many lines of the time tracking view: writes the worked
 * time (clock times by default, or the dispatcher's corrections) into the
 * assignment's ShiftTimeAdjustment, marked as validated. Payroll and
 * compliance already read the adjustment. All-or-nothing.
 */
final class ShiftTimeValidationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly TimeTracker $timeTracker,
        private readonly TimeTrackingConfig $config)
    {}

    /**
     * @param ShiftTimeValidationInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ShiftTimeTracking
    {
        $currentUser = $this->security->getUser();
        $now = Carbon::now()->toDateTime();
        $repository = $this->entityManager->getRepository(ShiftAssignment::class);

        $validated = [];

        foreach ($data->entries as $line) {
            if (!is_array($line) || !isset($line['assignment'])) {
                throw new BadRequestHttpException('Each entry requires an assignment');
            }

            $assignment = $repository->find((int) $line['assignment']);
            if (null === $assignment) {
                throw new BadRequestHttpException(sprintf('Assignment %s not found', $line['assignment']));
            }

            $raw = $this->timeTracker->rawEntryFor($assignment);
            $suggested = TimeTracker::suggestedTimes($raw);

            $startsAt = $this->parseDate($line['startsAt'] ?? null) ?? $suggested['startsAt'];
            $endsAt = $this->parseDate($line['endsAt'] ?? null) ?? $suggested['endsAt'];
            $breakMinutes = isset($line['breakMinutes']) ? max(0, (int) $line['breakMinutes']) : $suggested['breakMinutes'];

            if (null === $startsAt || null === $endsAt) {
                throw new BadRequestHttpException(sprintf(
                    'Assignment %d has no complete clock-in/clock-out, startsAt and endsAt are required',
                    $assignment->getId()
                ));
            }

            if ($endsAt <= $startsAt) {
                throw new BadRequestHttpException('endsAt must be after startsAt');
            }

            $adjustment = $assignment->getAdjustment() ?? new ShiftTimeAdjustment();
            $adjustment->setStartsAt($startsAt);
            $adjustment->setEndsAt($endsAt);
            $adjustment->setBreakMinutes($breakMinutes);
            if (array_key_exists('comment', $line)) {
                $adjustment->setComment($line['comment']);
            }
            $adjustment->setReportedBy($currentUser);
            // Clock times validated as-is keep the "duty" source, a
            // dispatcher's correction is a (validated) report
            $corrected = !empty($line['startsAt']) || !empty($line['endsAt']);
            $adjustment->setSource(count($raw['sessions']) > 0 && !$corrected
                ? ShiftTimeAdjustment::SOURCE_DUTY
                : ShiftTimeAdjustment::SOURCE_REPORT);
            $adjustment->validate($currentUser, $now);

            $assignment->setAdjustment($adjustment);
            $this->entityManager->persist($adjustment);

            $validated[] = $assignment;
        }

        $this->entityManager->flush();

        return new ShiftTimeTracking(
            null,
            $this->config->isEnabled(),
            array_map(fn (ShiftAssignment $a) => $this->timeTracker->entryFor($a), $validated)
        );
    }

    private function parseDate(mixed $value): ?\DateTime
    {
        if (empty($value)) {
            return null;
        }

        try {
            return new \DateTime((string) $value);
        } catch (\Exception $e) {
            throw new BadRequestHttpException(sprintf('Invalid date "%s"', $value));
        }
    }
}
