<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\Exception\SubcontractCancelRefusedException;
use AppBundle\Service\Subcontracting\SubcontractCanceller;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cancelling tasks we handed to a subcontractor stops the subcontractor
 * first, or is refused once it has picked the delivery up.
 *
 * Tasks are cancelled from many places (dispatch board, store, API, order
 * cancellation), so this is checked when the cancellation is flushed, like
 * SubcontractAssignmentSubscriber, and before TaskSubscriber, so a refused
 * cancellation records no event.
 *
 * @see docs/subcontracting.md
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 40, connection: 'default')]
class SubcontractCancellationSubscriber
{
    public function __construct(private SubcontractCanceller $canceller)
    {
    }

    /**
     * @throws ConflictHttpException when the subcontractor can't stop
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $uow = $entityManager->getUnitOfWork();

        $cancelled = array_filter(
            $uow->getScheduledEntityUpdates(),
            fn(object $entity) => $entity instanceof Task
                && !is_null($entity->getSubcontract())
                && !$entity->getSubcontract()->getState()->isFinal()
                && Task::STATUS_CANCELLED === ($uow->getEntityChangeSet($entity)['status'][1] ?? null)
        );

        // Grouped by subcontract: the tasks of one delivery share it
        $groups = [];
        foreach ($cancelled as $task) {
            $groups[$task->getSubcontract()->getId()][] = $task;
        }

        foreach ($groups as $tasks) {
            $this->cancel($tasks[0]->getSubcontract(), $tasks, $entityManager);
        }
    }

    /**
     * @param Task[] $tasks
     */
    private function cancel(Subcontract $subcontract, array $tasks, EntityManagerInterface $entityManager): void
    {
        try {
            $this->canceller->cancel($subcontract, ...$tasks);
        } catch (SubcontractCancelRefusedException $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        $uow = $entityManager->getUnitOfWork();
        $uow->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(Subcontract::class), $subcontract);
        foreach ($subcontract->getTasks() as $task) {
            if ($uow->isInIdentityMap($task)) {
                $uow->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(Task::class), $task);
            }
        }
    }
}
