<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Message\Subcontracting\ContractorEvent;
use Carbon\Carbon;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Tells a contractor coop what happens to the requests it sent us.
 *
 * The events are sent asynchronously, see AppBundle\MessageHandler\Subcontracting\SendContractorEvent.
 * Tasks are identified by the contractor's own reference, which we keep in their metadata.
 *
 * Decisions taken while receiving a request (automatic acceptance or rejection)
 * are not sent: the contractor reads them in the response to its request.
 *
 * @see docs/subcontracting.md
 */
class ContractorNotifier
{
    public function __construct(private MessageBusInterface $messageBus)
    {
    }

    public function requestAccepted(SubcontractRequest $request): void
    {
        $this->dispatch(ContractorEvent::REQUEST_ACCEPTED, $request);
    }

    public function requestRejected(SubcontractRequest $request): void
    {
        $this->dispatch(ContractorEvent::REQUEST_REJECTED, $request, [
            'reason' => $request->getRejectionReason(),
        ]);
    }

    public function requestReleased(SubcontractRequest $request): void
    {
        $this->dispatch(ContractorEvent::REQUEST_RELEASED, $request, [
            'reason' => $request->getRejectionReason(),
        ]);
    }

    public function requestCancelled(SubcontractRequest $request): void
    {
        $this->dispatch(ContractorEvent::REQUEST_CANCELLED, $request);
    }

    public function taskStarted(SubcontractRequest $request, Task $task): void
    {
        $this->dispatch(ContractorEvent::TASK_STARTED, $request, [
            'ref' => $this->getRef($task),
            'at' => $this->happenedAt($task),
        ]);
    }

    public function taskDone(SubcontractRequest $request, Task $task, ?string $notes): void
    {
        $this->dispatch(ContractorEvent::TASK_DONE, $request, [
            'ref' => $this->getRef($task),
            'at' => $this->happenedAt($task),
            'notes' => $notes ?? '',
            'contactName' => $request->getSignatory($task),
        ], $task);
    }

    public function taskFailed(SubcontractRequest $request, Task $task, ?string $notes, ?string $failureReasonCode): void
    {
        $this->dispatch(ContractorEvent::TASK_FAILED, $request, [
            'ref' => $this->getRef($task),
            'at' => $this->happenedAt($task),
            'failureReasonCode' => $failureReasonCode,
            'notes' => $notes ?? '',
        ], $task);
    }

    public function taskIncident(SubcontractRequest $request, Task $task, Incident $incident): void
    {
        $this->dispatch(ContractorEvent::TASK_INCIDENT, $request, [
            'ref' => $this->getRef($task),
            'at' => $this->happenedAt($task),
            'title' => $incident->getTitle(),
            'failureReasonCode' => $incident->getFailureReasonCode(),
            'description' => $incident->getDescription(),
        ]);
    }

    /**
     * Photos added once the task was completed: the others go with task.done or task.failed.
     */
    public function taskImages(SubcontractRequest $request, Task $task): void
    {
        $this->dispatch(ContractorEvent::TASK_IMAGES, $request, [
            'ref' => $this->getRef($task),
            'at' => $this->happenedAt($task),
        ], $task);
    }

    /**
     * The ETA is null once the task has no courier anymore.
     */
    public function taskEta(SubcontractRequest $request, Task $task): void
    {
        $this->dispatch(ContractorEvent::TASK_ETA, $request, [
            'ref' => $this->getRef($task),
            'eta' => $task->getEta()?->format(\DateTimeInterface::ATOM),
        ]);
    }

    private function dispatch(string $type, SubcontractRequest $request, array $data = [], ?Task $task = null): void
    {
        $this->messageBus->dispatch(new ContractorEvent(
            Uuid::uuid4()->toString(),
            $type,
            $request->getId(),
            $this->now(),
            $data,
            $task?->getId(),
        ));
    }

    private function getRef(Task $task): string
    {
        return $task->getMetadata()[SubcontractRequest::TASK_REF_METADATA] ?? '';
    }

    /**
     * Down a chain, our subcontractor did it before we heard about it.
     */
    private function happenedAt(Task $task): string
    {
        return $task->getHappenedAt()?->format(\DateTimeInterface::ATOM) ?? $this->now();
    }

    private function now(): string
    {
        return Carbon::now()->format(\DateTimeInterface::ATOM);
    }
}
