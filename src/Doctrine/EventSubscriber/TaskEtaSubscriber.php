<?php

declare(strict_types=1);

namespace AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Entity\TaskListRepository;
use AppBundle\Service\Eta\TaskListEtaUpdater;
use Carbon\CarbonImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;

/**
 * Recomputes the ETAs of a courier's tasks when their route changes:
 *
 * - a task is assigned or unassigned, or the list is reordered: its items change,
 * - the list changes vehicle: the route leaves from another warehouse,
 * - a task of the list is done, failed or cancelled: the route starts further on.
 *
 * It hooks into the flush rather than the domain events: `TaskDone` is
 * dispatched before the new status is even written, `TaskAssigned` from
 * onFlush, so a handler would compute from the route as it was before.
 *
 * Runs after the subscribers that sync assignments into task list items (32)
 * and recompute the list's distance (16), see the priorities.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: 8, connection: 'default')]
class TaskEtaSubscriber
{
    private const COMPLETED_STATUSES = [Task::STATUS_DONE, Task::STATUS_FAILED, Task::STATUS_CANCELLED];

    public function __construct(
        private readonly TaskListEtaUpdater $etaUpdater,
        private readonly TaskListRepository $taskListRepository,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        $taskLists = array_filter(
            [
                ...$this->getTaskListsWithChangedItems($uow),
                ...$this->getTaskListsWithChangedVehicle($uow),
                ...$this->getTaskListsWithCompletedTask($uow),
            ],
            fn(TaskList $taskList) => !$uow->isScheduledForDelete($taskList)
        );

        if (empty($taskLists)) {
            return;
        }

        // The same list may have changed in more than one way
        $taskLists = array_combine(
            array_map(fn(TaskList $taskList) => spl_object_id($taskList), $taskLists),
            $taskLists
        );

        // Carbon, so that the date mocked in tests applies
        $now = CarbonImmutable::now();
        $metadata = $em->getClassMetadata(Task::class);

        foreach ($taskLists as $taskList) {
            foreach ($this->etaUpdater->update($taskList, $now) as $task) {
                $uow->recomputeSingleEntityChangeSet($metadata, $task);
            }
        }
    }

    /**
     * @return array<int,TaskList>
     */
    private function getTaskListsWithChangedItems(UnitOfWork $uow): array
    {
        $items = array_filter(
            [
                ...$uow->getScheduledEntityInsertions(),
                ...$uow->getScheduledEntityUpdates(),
                ...$uow->getScheduledEntityDeletions(),
            ],
            fn(object $entity) => $entity instanceof Item
        );

        // An item taken off its list has no parent anymore, the change set still knows it
        return array_values(array_filter(array_map(
            fn(Item $item) => $item->getParent() ?? ($uow->getEntityChangeSet($item)['parent'][0] ?? null),
            $items
        )));
    }

    /**
     * @return array<int,TaskList>
     */
    private function getTaskListsWithChangedVehicle(UnitOfWork $uow): array
    {
        return array_values(array_filter(
            $uow->getScheduledEntityUpdates(),
            fn(object $entity) => $entity instanceof TaskList && isset($uow->getEntityChangeSet($entity)['vehicle'])
        ));
    }

    /**
     * @return array<int,TaskList>
     */
    private function getTaskListsWithCompletedTask(UnitOfWork $uow): array
    {
        $tasks = array_filter(
            $uow->getScheduledEntityUpdates(),
            fn(object $entity) => $entity instanceof Task && $entity->isAssigned()
                && in_array($uow->getEntityChangeSet($entity)['status'][1] ?? null, self::COMPLETED_STATUSES, true)
        );

        return array_values(array_filter(array_map(
            fn(Task $task) => $this->taskListRepository->findTaskListContainingTask($task, $task->getAssignedCourier()),
            $tasks
        )));
    }
}
