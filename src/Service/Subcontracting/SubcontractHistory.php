<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Domain\Task\Event\TaskSubcontractReturned;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Writes in the history of our tasks why they came back from a subcontractor.
 *
 * Recorded through the event bus like any task event: it lands in the task's
 * history when the subcontract is flushed.
 */
class SubcontractHistory
{
    public function __construct(private MessageBusInterface $eventBus)
    {
    }

    public function returned(Subcontract $subcontract): void
    {
        foreach ($subcontract->getTasks() as $task) {
            // Cancelled with the subcontract: they did not come back
            if (Task::STATUS_CANCELLED === $task->getStatus()) {
                continue;
            }

            $this->eventBus->dispatch(new TaskSubcontractReturned(
                $task,
                $subcontract->getSubcontractor()->getName(),
                $subcontract->getState()->value,
                $subcontract->getRejectionReason() ?: null,
            ));
        }
    }
}
