<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Assigning a task we handed to a subcontractor to one of our couriers.
 *
 * While the subcontractor hasn't answered, our dispatchers may still assign
 * the tasks: the request is withdrawn first, so two couriers never go to the
 * same pickup. Once the subcontractor has accepted, assigning is refused.
 *
 * Tasks are assigned from many places (dispatch board, task lists, tours,
 * API, deliveries), so this is checked when the assignment is flushed. It runs
 * after TourSubscriber, which assigns the tasks of a tour, and before
 * TaskSubscriber, so a refused assignment records no event.
 *
 * @see docs/subcontracting.md
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 40, connection: 'default')]
class SubcontractAssignmentSubscriber
{
    public function __construct(
        private SubcontractorClient $client,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @throws ConflictHttpException when the subcontractor has accepted, or hasn't received the request yet
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $uow = $entityManager->getUnitOfWork();

        $assigned = array_filter(
            $uow->getScheduledEntityUpdates(),
            fn(object $entity) => $entity instanceof Task
                && !is_null($entity->getSubcontract())
                && !is_null($uow->getEntityChangeSet($entity)['assignedTo'][1] ?? null)
        );

        // Keyed by id: the tasks of one delivery share their subcontract
        $subcontracts = array_column(
            array_map(fn(Task $task) => ['id' => $task->getSubcontract()->getId(), 'subcontract' => $task->getSubcontract()], $assigned),
            'subcontract',
            'id'
        );

        foreach ($subcontracts as $subcontract) {
            $this->withdraw($subcontract, $entityManager);
        }
    }

    private function withdraw(Subcontract $subcontract, EntityManagerInterface $entityManager): void
    {
        $name = $subcontract->getSubcontractor()->getName();

        if ($subcontract->isAccepted()) {
            throw new ConflictHttpException(sprintf('This delivery is done by %s, it can\'t be assigned', $name));
        }

        // Still being sent: we can't withdraw it before we know its id on the other side
        if (!$subcontract->isReceived()) {
            throw new ConflictHttpException(sprintf('This delivery is being sent to %s, try again in a moment', $name));
        }

        try {
            $this->client->withdraw($subcontract);
        } catch (RequestAlreadyAcceptedException $e) {
            throw new ConflictHttpException(sprintf('%s has just accepted this delivery, it can\'t be assigned', $name), $e);
        }

        $subcontract->withdraw();

        $uow = $entityManager->getUnitOfWork();
        $uow->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(Subcontract::class), $subcontract);
        foreach ($subcontract->getTasks() as $task) {
            $uow->recomputeSingleEntityChangeSet($entityManager->getClassMetadata(Task::class), $task);
        }

        $this->subcontractingLogger->info('Subcontract withdrawn: a dispatcher assigned its tasks', [
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
        ]);
    }
}
