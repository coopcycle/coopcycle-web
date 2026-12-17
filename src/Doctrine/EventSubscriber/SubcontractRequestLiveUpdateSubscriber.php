<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Message\Subcontracting\SubcontractRequestUpdated;
use AppBundle\Service\LiveUpdates;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Tells the dispatch boards when a request from a contractor comes in or
 * changes state (accepted, refused, expired, withdrawn by the contractor),
 * so the list of requests is never out of date.
 */
#[AsDoctrineListener(event: Events::onFlush, connection: 'default')]
#[AsDoctrineListener(event: Events::postFlush, connection: 'default')]
class SubcontractRequestLiveUpdateSubscriber
{
    /**
     * @var SubcontractRequest[]
     */
    private array $changed = [];

    public function __construct(private LiveUpdates $liveUpdates)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof SubcontractRequest) {
                $this->changed[spl_object_id($entity)] = $entity;
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof SubcontractRequest && isset($uow->getEntityChangeSet($entity)['state'])) {
                $this->changed[spl_object_id($entity)] = $entity;
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        // Emptied first: publishing may flush again
        $changed = $this->changed;
        $this->changed = [];

        foreach ($changed as $request) {
            $this->liveUpdates->toDispatchers(new SubcontractRequestUpdated(), [
                'state' => $request->getState()->value,
                'contractorName' => $request->getContractorName(),
            ]);
        }
    }
}
