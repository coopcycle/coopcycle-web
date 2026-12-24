<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use AppBundle\Message\Subcontracting\SubcontractEventApplied;
use AppBundle\Service\Subcontracting\SubcontractEventApplier;
use Carbon\Carbon;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Applies an event the subcontractor sent us, once.
 *
 * An event that comes too early (a task event before the acceptance, the
 * dropoff before the pickup) throws, so Messenger applies it again later.
 *
 * The events of a subcontract are applied one at a time: the photos of a task
 * come in several events within seconds, and each one must see what the others
 * already copied.
 */
class ApplySubcontractEventHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubcontractEventApplier $applier,
        private MessageBusInterface $eventBus,
    ) {
    }

    #[AsMessageHandler]
    public function __invoke(ApplySubcontractEvent $message): void
    {
        /** @var ?SubcontractEvent $event */
        $event = $this->entityManager->getRepository(SubcontractEvent::class)->find($message->getEventId());
        if (is_null($event) || $event->isApplied()) {
            return;
        }

        // Not wrapInTransaction(): it closes the entity manager when the event comes too early
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->refresh($event->getSubcontract(), LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($event);

            // Applied while we waited for the lock
            if (!$event->isApplied()) {
                $this->applier->apply($event);
                $event->applied(Carbon::now());

                $this->entityManager->flush();
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->forgetTime($event);

            throw $e;
        }

        $this->eventBus->dispatch(
            (new Envelope(new SubcontractEventApplied($event)))->with(new DispatchAfterCurrentBusStamp())
        );
    }

    /**
     * The events of the tasks and the orders are only handled after the message
     * that caused them. They write the history, with the time it happened at the
     * subcontractor's, and nothing saves it after us.
     */
    #[AsMessageHandler]
    public function saveHistory(SubcontractEventApplied $message): void
    {
        $this->entityManager->flush();
        $this->forgetTime($message->getEvent());
    }

    /**
     * What is recorded next on these tasks is not about this event.
     */
    private function forgetTime(SubcontractEvent $event): void
    {
        foreach ($event->getSubcontract()->getTasks() as $task) {
            $task->setHappenedAt(null);
        }
    }
}
