<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\ContractorTaskGuard;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Refuses to cancel the tasks of a delivery we accepted from a contractor:
 * our dispatchers give it back instead, so the contractor knows.
 *
 * Tasks are cancelled from many places (dispatch board, task modal, API,
 * order cancellation), so this is checked when the cancellation is flushed,
 * before TaskSubscriber, so a refused cancellation records no event.
 *
 * @see docs/subcontracting.md
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 40, connection: 'default')]
class ContractorTaskCancellationSubscriber
{
    public function __construct(private ContractorTaskGuard $guard)
    {
    }

    /**
     * @throws ConflictHttpException
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $uow = $entityManager->getUnitOfWork();

        $cancelled = array_filter(
            $uow->getScheduledEntityUpdates(),
            fn(object $entity) => $entity instanceof Task
                && Task::STATUS_CANCELLED === ($uow->getEntityChangeSet($entity)['status'][1] ?? null)
        );

        if (empty($cancelled)) {
            return;
        }

        $refusal = $this->guard->refusalToCancel($entityManager, ...array_values($cancelled));
        if (!is_null($refusal)) {
            throw new ConflictHttpException($refusal);
        }
    }
}
