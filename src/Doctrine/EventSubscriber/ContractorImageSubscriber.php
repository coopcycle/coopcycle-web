<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Tells a contractor coop when a photo is added to a task it already knows is completed.
 *
 * The app uploads its photos one request at a time, on either side of "done":
 * the ones there before go with task.done, the others would never be sent.
 * A photo is attached either when it is created (CreateImage) or later
 * (AddImagesToTasks), and copied from our own subcontractor down a chain.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 0, connection: 'default')]
#[AsDoctrineListener(event: Events::postFlush, connection: 'default')]
class ContractorImageSubscriber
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

        foreach (array_merge($uow->getScheduledEntityInsertions(), $uow->getScheduledEntityUpdates()) as $entity) {
            if (!$entity instanceof TaskImage || !array_key_exists('task', $uow->getEntityChangeSet($entity))) {
                continue;
            }

            $task = $entity->getTask();
            if (is_null($task) || !isset($task->getMetadata()[SubcontractRequest::TASK_REF_METADATA])) {
                continue;
            }

            // Completed in this very flush, the event about it carries the photos
            if ($task->isCompleted() && !array_key_exists('status', $uow->getEntityChangeSet($task))) {
                $this->changed[spl_object_id($task)] = $task;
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
            /** @var ?SubcontractRequest $request */
            $request = $repository->findOneBy(['delivery' => $task->getDelivery()]);

            if (!is_null($request) && $request->isAccepted()) {
                $this->notifier->taskImages($request, $task);
            }
        }
    }
}
