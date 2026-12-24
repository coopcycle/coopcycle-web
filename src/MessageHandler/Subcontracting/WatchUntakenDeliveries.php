<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Domain\Task\Event\TaskAssigned;
use AppBundle\Domain\Task\Event\TaskCancelled;
use AppBundle\Domain\Task\Event\TaskSubcontractReturned;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Enum\SubcontractState;
use AppBundle\Entity\Task;
use AppBundle\Message\Subcontracting\CheckDeliveryTaken;
use AppBundle\Message\Subcontracting\SendSubcontract;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A central node has no couriers: a delivery that no subcontractor does will
 * not be done. It gets an incident until it is sent, cancelled or assigned.
 *
 * Does nothing on the other instances, where a delivery that stays is ours.
 *
 * @see docs/subcontracting.md
 */
class WatchUntakenDeliveries
{
    // The subcontract is often flushed after the event that says it changed
    private const DELAY = 10000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CreateIncident $createIncident,
        private MessageBusInterface $eventBus,
        private TranslatorInterface $translator,
        private bool $centralNodeEnabled = false,
    ) {
    }

    #[AsMessageHandler]
    public function onReturned(TaskSubcontractReturned $event): void
    {
        // One event for each task: once is enough for the delivery
        if (!$this->centralNodeEnabled || !$event->getTask()->isPickup()) {
            return;
        }

        ['subcontractor' => $subcontractor, 'state' => $state, 'notes' => $reason] = $event->toPayload();

        $key = match (SubcontractState::tryFrom($state)) {
            SubcontractState::REJECTED => 'subcontracting.untaken.rejected',
            SubcontractState::RELEASED => 'subcontracting.untaken.released',
            SubcontractState::EXPIRED => 'subcontracting.untaken.expired',
            SubcontractState::UNREACHABLE => 'subcontracting.untaken.unreachable',
            default => 'subcontracting.untaken.cancelled',
        };

        $this->checkLater($event->getTask(), $key, [
            '%subcontractor%' => $subcontractor,
            '%reason%' => $reason,
        ]);
    }

    #[AsMessageHandler]
    public function onAssignedOrCancelled(TaskAssigned|TaskCancelled $event): void
    {
        if ($this->centralNodeEnabled && $event->getTask()->isPickup()) {
            $this->checkLater($event->getTask());
        }
    }

    /**
     * Sent, whatever the answer will be: a refusal opens another incident.
     */
    #[AsMessageHandler]
    public function onSent(SendSubcontract $message): void
    {
        if (!$this->centralNodeEnabled) {
            return;
        }

        $delivery = $this->entityManager->getRepository(Subcontract::class)
            ->find($message->getSubcontractId())?->getDelivery();

        if (!is_null($delivery)) {
            $this->closeIncidents($delivery);
        }
    }

    #[AsMessageHandler]
    public function onCheck(CheckDeliveryTaken $message): void
    {
        if (!$this->centralNodeEnabled) {
            return;
        }

        $delivery = $this->entityManager->getRepository(Delivery::class)->find($message->getDeliveryId());
        if (is_null($delivery)) {
            return;
        }

        if (!$this->isUntaken($delivery)) {
            $this->closeIncidents($delivery);

            return;
        }

        // Only a new reason opens an incident: checking again changes nothing
        if (is_null($message->getReason()) || !empty($this->getOpenIncidents($delivery))) {
            return;
        }

        $incident = new Incident();
        $incident->setTitle($this->translator->trans('subcontracting.untaken.title', [
            '%delivery%' => $delivery->getOrder()?->getNumber() ?? sprintf('#%d', $delivery->getId()),
        ]));
        $incident->setDescription($this->translator->trans($message->getReason(), $message->getParameters()));
        $incident->setFailureReasonCode(Incident::SUBCONTRACTOR_NEEDED);
        $incident->setPriority(Incident::PRIORITY_HIGH);
        $incident->setTask($delivery->getPickup());

        $this->createIncident->__invoke($incident, null);

        // The incident is flushed by CreateIncident, not the event it records on the task
        $this->entityManager->flush();
    }

    /**
     * @param array<string, string|null> $parameters
     */
    private function checkLater(Task $task, ?string $reason = null, array $parameters = []): void
    {
        $delivery = $task->getDelivery();
        if (is_null($delivery)) {
            return;
        }

        $this->eventBus->dispatch(
            new CheckDeliveryTaken($delivery->getId(), $reason, $parameters),
            [new DelayStamp(self::DELAY)]
        );
    }

    private function isUntaken(Delivery $delivery): bool
    {
        foreach ($delivery->getTasks() as $task) {
            $subcontract = $task->getSubcontract();
            $isWithSubcontractor = !is_null($subcontract) && !$subcontract->getState()->isFinal();

            if ($isWithSubcontractor || $task->isAssigned() || Task::STATUS_TODO !== $task->getStatus()) {
                return false;
            }
        }

        return true;
    }

    private function closeIncidents(Delivery $delivery): void
    {
        $incidents = $this->getOpenIncidents($delivery);
        if (empty($incidents)) {
            return;
        }

        foreach ($incidents as $incident) {
            $incident->setStatus(Incident::STATUS_CLOSED);
        }

        $this->entityManager->flush();
    }

    /**
     * @return Incident[]
     */
    private function getOpenIncidents(Delivery $delivery): array
    {
        return $this->entityManager->getRepository(Incident::class)->findBy([
            'task' => $delivery->getPickup(),
            'status' => Incident::STATUS_OPEN,
            'failureReasonCode' => Incident::SUBCONTRACTOR_NEEDED,
        ]);
    }
}
