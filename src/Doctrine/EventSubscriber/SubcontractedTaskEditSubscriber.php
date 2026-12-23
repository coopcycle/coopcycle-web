<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Address;
use AppBundle\Entity\Task;
use AppBundle\Entity\Task\Package as TaskPackage;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Refuses to change a delivery we sent to a subcontractor, while it waits for
 * their answer or once they accepted it: they work from the copy we sent, and
 * changes after hand-over are not passed on.
 *
 * Deliveries are changed from many places (delivery form, task modal, API),
 * so this is checked when the change is flushed.
 *
 * @see docs/subcontracting.md
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 40, connection: 'default')]
class SubcontractedTaskEditSubscriber
{
    /**
     * What the subcontractor received of a task
     */
    private const SENT_FIELDS = ['address', 'doneAfter', 'doneBefore', 'weight', 'comments'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @throws ConflictHttpException
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();

        foreach ($this->changedTasks($entityManager) as $task) {
            $subcontract = $task->getSubcontract();

            if (null !== $subcontract && ($subcontract->isPending() || $subcontract->isAccepted())) {
                throw new ConflictHttpException($this->translator->trans('subcontracting.edit.error.sent', [
                    '%subcontractor%' => $subcontract->getSubcontractor()?->getName(),
                ]));
            }
        }
    }

    /**
     * Completing a task puts the name of who signed on its address. That is
     * no edit of the delivery, and the deliveries of a store share the address
     * of its pickup: one of them being out must not block the others.
     */
    private function isSignatureOnly(Address $address, UnitOfWork $uow): bool
    {
        if (['contactName'] !== array_keys($uow->getEntityChangeSet($address))) {
            return false;
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Task
                && $entity->getAddress() === $address
                && $entity->isCompleted()
                && array_key_exists('status', $uow->getEntityChangeSet($entity))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return iterable<Task>
     */
    private function changedTasks(EntityManagerInterface $entityManager): iterable
    {
        $uow = $entityManager->getUnitOfWork();

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Task && !empty(array_intersect(self::SENT_FIELDS, array_keys($uow->getEntityChangeSet($entity))))) {
                yield $entity;
            }

            // An address edited in place: the task still points at it
            if ($entity instanceof Address && !is_null($entity->getId()) && !$this->isSignatureOnly($entity, $uow)) {
                yield from $entityManager->getRepository(Task::class)->findBy(['address' => $entity]);
            }
        }

        $packages = array_merge(
            $uow->getScheduledEntityInsertions(),
            $uow->getScheduledEntityUpdates(),
            $uow->getScheduledEntityDeletions(),
        );

        foreach ($packages as $entity) {
            if ($entity instanceof TaskPackage && !is_null($entity->getTask())) {
                yield $entity->getTask();
            }
        }
    }
}
