<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Task;

use AppBundle\Domain\Task\Event\TaskDone;
use AppBundle\Domain\Task\Event\TaskFailed;
use AppBundle\Domain\Task\Event\TaskIncidentReported;
use AppBundle\Domain\Task\Event\TaskStarted;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reports the progress of a delivery we do for a contractor coop.
 *
 * When we subcontracted that delivery further, our tasks are updated by the
 * events we receive, so the progress flows back up the chain one hop at a time.
 */
#[AsMessageHandler]
class NotifyContractor
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ContractorNotifier $notifier,
    ) {
    }

    public function __invoke(TaskStarted|TaskDone|TaskFailed|TaskIncidentReported $event): void
    {
        $task = $event->getTask();

        $delivery = $task->getDelivery();
        if (is_null($delivery)) {
            return;
        }

        /** @var ?SubcontractRequest $request */
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['delivery' => $delivery]);
        if (is_null($request)) {
            return;
        }

        match (true) {
            $event instanceof TaskStarted => $this->notifier->taskStarted($request, $task),
            $event instanceof TaskDone => $this->notifier->taskDone($request, $task, $event->getNotes()),
            $event instanceof TaskFailed => $this->notifier->taskFailed($request, $task, $event->getNotes(), $event->getReason()),
            $event instanceof TaskIncidentReported => $this->notifyIncident($request, $event),
        };
    }

    /**
     * Marking a task as failed with a reason also reports an incident, without
     * any Incident: the reason goes with task.failed instead.
     *
     * What our own dispatchers have to review (a price, an address) is not the
     * contractor's business: it is about our order, not theirs.
     */
    private function notifyIncident(SubcontractRequest $request, TaskIncidentReported $event): void
    {
        $incident = $event->getIncident();
        if (is_null($incident) || $incident->isInternalReview()) {
            return;
        }

        $this->notifier->taskIncident($request, $event->getTask(), $incident);
    }
}
