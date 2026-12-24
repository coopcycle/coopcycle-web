<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use AppBundle\Exception\TaskAlreadyCompletedException;
use AppBundle\Exception\TaskCancelledException;
use AppBundle\Message\Subcontracting\SubcontractReturned;
use AppBundle\Service\LiveUpdates;
use AppBundle\Service\Subcontracting\Exception\SubcontractNotAcceptedException;
use AppBundle\Service\TaskManager;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Applies to our subcontract and its tasks what the subcontractor tells us.
 *
 * Tasks change through TaskManager, as if our own courier had done them:
 * our webhooks, our messages to the customer and our tracking page follow.
 * An event that no longer applies (the subcontract or the task already moved on)
 * is logged and ignored, so that an event received twice changes nothing.
 * We may hear about it much later (retries, reconciliation): what we record and
 * report has the time it happened at the subcontractor's, see Task::getHappenedAt().
 *
 * @see docs/subcontracting.md
 */
class SubcontractEventApplier
{
    public function __construct(
        private TaskManager $taskManager,
        private RequestPayloadBuilder $requestPayloadBuilder,
        private TaskImageCopier $taskImageCopier,
        private CreateIncident $createIncident,
        private LiveUpdates $liveUpdates,
        private SubcontractHistory $history,
        private LoggerInterface $subcontractingLogger,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws SubcontractNotAcceptedException when a task event comes before the acceptance: retry later
     */
    public function apply(SubcontractEvent $event): void
    {
        match ($event->getType()) {
            SubcontractEvent::REQUEST_ACCEPTED => $this->accepted($event),
            SubcontractEvent::REQUEST_REJECTED => $this->rejected($event),
            SubcontractEvent::REQUEST_RELEASED => $this->released($event),
            SubcontractEvent::REQUEST_CANCELLED => $this->cancelled($event),
            SubcontractEvent::TASK_STARTED,
            SubcontractEvent::TASK_DONE,
            SubcontractEvent::TASK_FAILED,
            SubcontractEvent::TASK_INCIDENT,
            SubcontractEvent::TASK_IMAGES,
            SubcontractEvent::TASK_ETA => $this->taskEvent($event),
            default => $this->ignore($event, 'Unknown event type'),
        };
    }

    private function accepted(SubcontractEvent $event): void
    {
        $subcontract = $event->getSubcontract();
        if (!$subcontract->isPending()) {
            $this->ignore($event, 'Subcontract not pending');

            return;
        }

        $subcontract->accept($event->getOccurredAt());
        $this->logApplied($event);
    }

    private function rejected(SubcontractEvent $event): void
    {
        $subcontract = $event->getSubcontract();
        if (!$subcontract->isPending()) {
            $this->ignore($event, 'Subcontract not pending');

            return;
        }

        $subcontract->reject($event->getData()['reason'] ?? '', $event->getOccurredAt());
        $this->liveUpdates->toDispatchers(new SubcontractReturned($subcontract));
        $this->history->returned($subcontract);
        $this->logApplied($event);
    }

    private function released(SubcontractEvent $event): void
    {
        $subcontract = $event->getSubcontract();
        if (!$subcontract->isAccepted()) {
            $this->ignore($event, 'Subcontract not accepted');

            return;
        }

        $subcontract->release($event->getData()['reason'] ?? '');
        $this->liveUpdates->toDispatchers(new SubcontractReturned($subcontract));
        $this->history->returned($subcontract);
        $this->logApplied($event);
    }

    /**
     * Usually confirms the cancel we asked for. When our side of it was rolled
     * back (another task of the batch refused), the subcontractor no longer
     * does the delivery all the same: its tasks come back to us.
     */
    private function cancelled(SubcontractEvent $event): void
    {
        $subcontract = $event->getSubcontract();
        if (!$subcontract->isAccepted()) {
            $this->ignore($event, 'Subcontract not accepted');

            return;
        }

        $subcontract->cancel();
        $this->liveUpdates->toDispatchers(new SubcontractReturned($subcontract));
        $this->history->returned($subcontract);
        $this->logApplied($event);
    }

    private function taskEvent(SubcontractEvent $event): void
    {
        $subcontract = $event->getSubcontract();

        // We may not have applied the acceptance yet
        if ($subcontract->isPending()) {
            throw new SubcontractNotAcceptedException(sprintf('Subcontract %s is not accepted yet', $subcontract->getId()));
        }

        // The tasks are ours again
        if (!in_array($subcontract->getState(), [SubcontractState::ACCEPTED, SubcontractState::COMPLETED, SubcontractState::FAILED], true)) {
            $this->ignore($event, 'Subcontract tasks were given back');

            return;
        }

        $task = $this->findTask($subcontract, $event->getData()['ref'] ?? '');
        if (is_null($task)) {
            $this->ignore($event, 'Unknown task');

            return;
        }

        $task->setHappenedAt($this->getHappenedAt($event));

        match ($event->getType()) {
            SubcontractEvent::TASK_STARTED => $this->taskStarted($event, $task),
            SubcontractEvent::TASK_DONE => $this->taskDone($event, $task),
            SubcontractEvent::TASK_FAILED => $this->taskFailed($event, $task),
            SubcontractEvent::TASK_INCIDENT => $this->taskIncident($event, $task),
            SubcontractEvent::TASK_IMAGES => $this->taskImages($event, $task),
            SubcontractEvent::TASK_ETA => $this->taskEta($event, $task),
            default => null,
        };
    }

    private function taskStarted(SubcontractEvent $event, Task $task): void
    {
        $this->taskManager->start($task);
        $this->logApplied($event, $task);
    }

    private function taskDone(SubcontractEvent $event, Task $task): void
    {
        $subcontract = $event->getSubcontract();
        $data = $event->getData();

        if ($task->isCompleted() || $task->isCancelled()) {
            $this->ignore($event, 'Task already completed or cancelled', $task);

            return;
        }

        $this->taskImageCopier->copy($task, $subcontract->getSubcontractor(), $data['images'] ?? []);

        try {
            // Throws PreviousTaskNotCompletedException when the pickup's event is not applied yet: retried
            $this->taskManager->markAsDone(
                $task,
                $this->nullIfEmpty($data['notes'] ?? null),
                $this->nullIfEmpty($data['contactName'] ?? null),
            );
        } catch (TaskAlreadyCompletedException|TaskCancelledException $e) {
            $this->ignore($event, $e->getMessage(), $task);

            return;
        }

        if ($subcontract->isAccepted() && $subcontract->isDone()) {
            $subcontract->complete();
        }

        $this->logApplied($event, $task);
    }

    private function taskFailed(SubcontractEvent $event, Task $task): void
    {
        $subcontract = $event->getSubcontract();
        $data = $event->getData();

        if ($task->isCompleted() || $task->isCancelled()) {
            $this->ignore($event, 'Task already completed or cancelled', $task);

            return;
        }

        $this->taskImageCopier->copy($task, $subcontract->getSubcontractor(), $data['images'] ?? []);

        $notes = $this->nullIfEmpty($data['notes'] ?? null);
        $reason = $this->nullIfEmpty($data['failureReasonCode'] ?? null);

        // Before the failure, so that a contractor of ours gets them in that order too
        if (!$this->isFailureReported($task, $reason)) {
            $this->reportFailure($event, $task, $notes, $reason);
        }

        try {
            $this->taskManager->markAsFailed($task, $notes, null, $reason, incidentReported: true);
        } catch (TaskAlreadyCompletedException|TaskCancelledException $e) {
            $this->ignore($event, $e->getMessage(), $task);

            return;
        }

        if ($subcontract->isAccepted()) {
            $subcontract->fail();
        }

        $this->logApplied($event, $task);
    }

    /**
     * Whether the subcontractor (or one of our dispatchers) already told why
     * with an incident. Being late is not failing.
     */
    private function isFailureReported(Task $task, ?string $reason): bool
    {
        return $task->getIncidents()->exists(
            fn(int $key, Incident $incident): bool => is_null($reason)
                ? !$incident->isInternalReview() && 'LATE' !== $incident->getFailureReasonCode()
                : $reason === $incident->getFailureReasonCode()
        );
    }

    /**
     * RDC and EDI clients only hear about a failure through an incident: RDC
     * when it is opened, EDI when a dispatcher reports it from there.
     */
    private function reportFailure(SubcontractEvent $event, Task $task, ?string $notes, ?string $reason): void
    {
        $incident = new Incident();
        $incident->setTask($task);
        $incident->setFailureReasonCode($reason);
        // Otherwise it is titled after its reason
        if (is_null($reason)) {
            $incident->setTitle($this->translator->trans('subcontracting.incident.failed'));
        }
        if (!is_null($notes)) {
            $incident->setDescription($notes);
        }
        $incident->setCreatedAt($this->getHappenedAt($event));

        $this->createIncident->__invoke($incident, null);
    }

    /**
     * Photos their courier added after completing the task. It may come before
     * we applied that: the photos wait on the task.
     */
    private function taskImages(SubcontractEvent $event, Task $task): void
    {
        if ($task->isCancelled()) {
            $this->ignore($event, 'Task cancelled', $task);

            return;
        }

        $this->taskImageCopier->copy($task, $event->getSubcontract()->getSubcontractor(), $event->getData()['images'] ?? []);
        $this->logApplied($event, $task);
    }

    private function taskIncident(SubcontractEvent $event, Task $task): void
    {
        $data = $event->getData();

        $incident = new Incident();
        $incident->setTask($task);
        $incident->setTitle($data['title'] ?? '');
        $incident->setFailureReasonCode($this->nullIfEmpty($data['failureReasonCode'] ?? null));
        if (!empty($data['description'])) {
            $incident->setDescription($data['description']);
        }

        $incident->setCreatedAt($this->getHappenedAt($event));

        $this->createIncident->__invoke($incident, null);
        $this->logApplied($event, $task);
    }

    /**
     * Not through TaskManager: an ETA is no step of the task, nothing else follows.
     * Our dispatchers and our tracking page read it from the task.
     */
    private function taskEta(SubcontractEvent $event, Task $task): void
    {
        if ($task->isCompleted() || $task->isCancelled()) {
            $this->ignore($event, 'Task already completed or cancelled', $task);

            return;
        }

        // Events can be applied out of order, after a retry
        if ($this->hasNewerEta($event)) {
            $this->ignore($event, 'A newer ETA was already applied', $task);

            return;
        }

        $eta = $event->getData()['eta'] ?? null;
        $task->setEta(empty($eta) ? null : $this->inOurTimezone(new \DateTime($eta)));

        $this->logApplied($event, $task);
    }

    private function hasNewerEta(SubcontractEvent $event): bool
    {
        $others = $this->entityManager->getRepository(SubcontractEvent::class)->findBy([
            'subcontract' => $event->getSubcontract(),
            'type' => SubcontractEvent::TASK_ETA,
        ]);

        foreach ($others as $other) {
            if ($other->isApplied()
                && ($other->getData()['ref'] ?? null) === ($event->getData()['ref'] ?? null)
                && $other->getOccurredAt() > $event->getOccurredAt()) {
                return true;
            }
        }

        return false;
    }

    private function findTask(Subcontract $subcontract, string $ref): ?Task
    {
        foreach ($subcontract->getTasks() as $task) {
            if ($this->requestPayloadBuilder->getRef($task) === $ref) {
                return $task;
            }
        }

        return null;
    }

    /**
     * Never in the future, whatever their clock says.
     */
    private function getHappenedAt(SubcontractEvent $event): \DateTime
    {
        $at = \DateTime::createFromFormat(\DateTimeInterface::ATOM, (string) ($event->getData()['at'] ?? ''));

        return $this->inOurTimezone(min($at ?: $event->getOccurredAt(), Carbon::now()));
    }

    /**
     * Dates are stored without their timezone: the subcontractor may have another one.
     */
    private function inOurTimezone(\DateTimeInterface $date): \DateTime
    {
        return \DateTime::createFromInterface($date)->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return empty($value) ? null : $value;
    }

    private function logApplied(SubcontractEvent $event, ?Task $task = null): void
    {
        $this->subcontractingLogger->info('Event applied', $this->getLogContext($event, $task));
    }

    private function ignore(SubcontractEvent $event, string $why, ?Task $task = null): void
    {
        $this->subcontractingLogger->info(sprintf('Event ignored: %s', $why), $this->getLogContext($event, $task));
    }

    private function getLogContext(SubcontractEvent $event, ?Task $task): array
    {
        $subcontract = $event->getSubcontract();

        return array_filter([
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
            'subcontract_state' => $subcontract->getState()->value,
            'event' => $event->getType(),
            'event_id' => $event->getId(),
            'task_id' => $task?->getId(),
        ], fn (mixed $value): bool => !is_null($value));
    }
}
