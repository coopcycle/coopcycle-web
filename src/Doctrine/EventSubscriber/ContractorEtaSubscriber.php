<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Tells a contractor coop when the ETA of a task we do for it changes.
 *
 * The ETA changes in a flush, see TaskEtaSubscriber, which runs before this one.
 * When we subcontracted the delivery further, the ETA comes from the event our
 * own subcontractor sent us, so it flows back up the chain one hop at a time.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 0, connection: 'default')]
#[AsDoctrineListener(event: Events::postFlush, connection: 'default')]
class ContractorEtaSubscriber
{
    /**
     * @var array<int,Task>
     */
    private array $changed = [];

    public function __construct(private ContractorNotifier $notifier)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Task
                && isset($entity->getMetadata()[SubcontractRequest::TASK_REF_METADATA])
                && array_key_exists('eta', $uow->getEntityChangeSet($entity))) {
                $this->changed[spl_object_id($entity)] = $entity;
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if (empty($this->changed)) {
            return;
        }

        $tasks = $this->changed;
        $this->changed = [];

        $repository = $args->getObjectManager()->getRepository(SubcontractRequest::class);

        foreach ($tasks as $task) {
            if ($task->isCompleted() || $task->isCancelled()) {
                continue;
            }

            /** @var ?SubcontractRequest $request */
            $request = $repository->findOneBy(['delivery' => $task->getDelivery()]);

            // Only the contractor of an accepted request is waiting for us
            if (!is_null($request) && $request->isAccepted()) {
                $this->notifier->taskEta($request, $task);
            }
        }
    }
}
