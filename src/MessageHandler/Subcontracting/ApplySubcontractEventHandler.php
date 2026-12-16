<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use AppBundle\Service\Subcontracting\SubcontractEventApplier;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Applies an event the subcontractor sent us, once.
 *
 * An event that comes too early (a task event before the acceptance, the
 * dropoff before the pickup) throws, so Messenger applies it again later.
 */
#[AsMessageHandler]
class ApplySubcontractEventHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubcontractEventApplier $applier,
    ) {
    }

    public function __invoke(ApplySubcontractEvent $message): void
    {
        /** @var ?SubcontractEvent $event */
        $event = $this->entityManager->getRepository(SubcontractEvent::class)->find($message->getEventId());
        if (is_null($event) || $event->isApplied()) {
            return;
        }

        $this->applier->apply($event);
        $event->applied(Carbon::now());

        $this->entityManager->flush();
    }
}
