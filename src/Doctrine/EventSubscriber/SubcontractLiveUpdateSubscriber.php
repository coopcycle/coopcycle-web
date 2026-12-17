<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use AppBundle\Message\Subcontracting\SubcontractUpdated;
use AppBundle\Service\LiveUpdates;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Sends the tasks of a subcontract to the dispatch boards when it is created
 * or changes state, so "Awaiting Coop B" becomes "Coop B" or goes away,
 * and the dispatchers are told when it is refused, expires or comes back.
 *
 * An acceptance changes no field of the tasks, so no "task:updated" is sent
 * for them: this is what the board needs instead. Subcontracts change in many
 * places (sending, the subcontractor's answer, its events, expiry, withdrawal),
 * hence a Doctrine listener.
 */
#[AsDoctrineListener(event: Events::onFlush, connection: 'default')]
#[AsDoctrineListener(event: Events::postFlush, connection: 'default')]
class SubcontractLiveUpdateSubscriber
{
    /**
     * @var Subcontract[]
     */
    private array $changed = [];

    public function __construct(
        private LiveUpdates $liveUpdates,
        private NormalizerInterface $normalizer,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Subcontract) {
                $this->changed[$entity->getId()] = $entity;
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Subcontract && isset($uow->getEntityChangeSet($entity)['state'])) {
                $this->changed[$entity->getId()] = $entity;
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        // Emptied first: publishing may flush again
        $changed = $this->changed;
        $this->changed = [];

        foreach ($changed as $subcontract) {
            $this->liveUpdates->toDispatchers(new SubcontractUpdated(), [
                // For the board to tell what happened ("Coop B refused delivery #12: …")
                'subcontract' => [
                    'state' => $subcontract->getState()->value,
                    'subcontractor' => $subcontract->getSubcontractor()->getName(),
                    'delivery' => $subcontract->getDelivery()->getId(),
                    'reason' => $subcontract->getRejectionReason(),
                ],
                'tasks' => array_map(
                    fn (Task $task): array => $this->normalizer->normalize($task, 'jsonld', ['groups' => ['task', 'delivery', 'address']]),
                    $subcontract->getTasks(),
                ),
            ]);
        }
    }
}
