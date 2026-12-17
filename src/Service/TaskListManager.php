<?php

namespace AppBundle\Service;

use ApiPlatform\Api\IriConverterInterface;
use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Entity\Tour;
use AppBundle\Exception\ItemBelongsToTourException;
use AppBundle\Exception\OrderChangesMembershipException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * A method that moves items to new positions must end with
 * `TaskList::sortItemsByPosition()`. Otherwise the `items` collection keeps
 * the old order until the list is reloaded, and everything reading it in the
 * same request gets the old order.
 */
class TaskListManager {

    private LoggerInterface $logger;

    public function __construct(
        protected EntityManagerInterface $entityManager,
        protected IriConverterInterface $iriConverter,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Run a mutation against a task list, holding its row for the duration.
     *
     * Every one of these mutations writes more rows than it sounds like:
     * putting an item on a list, or taking one off, closes up the positions
     * of everything around it. Two of them running at once therefore rewrite
     * the same set of `task_list_item` rows, and Doctrine does not promise to
     * flush them in the same order each time — so Postgres finds a lock cycle
     * and kills one of the transactions with a deadlock.
     *
     * Taking the parent row first turns that into a queue: a second writer
     * waits for the first to commit instead of interleaving with it. It works
     * only because every path that mutates a task list goes through here. One
     * that did not would still be able to close a cycle against the others.
     *
     * The list is also loaded inside the lock, so a mutation sees the state
     * the writer before it left behind rather than the state it read first.
     *
     * @param callable(TaskList): void $mutation
     *
     * @return TaskList|null the list, or null if there is no such list
     */
    public function withLockedList(int $taskListId, callable $mutation): ?TaskList
    {
        return $this->entityManager->wrapInTransaction(function () use ($taskListId, $mutation) {

            $taskList = $this->entityManager->getRepository(TaskList::class)
                ->find($taskListId, LockMode::PESSIMISTIC_WRITE);

            if (null === $taskList) {
                return null;
            }

            $mutation($taskList);

            return $taskList;
        });
    }

    /*
        Assign items (tours and tasks). Works like a PUT, i.e. remove items non-present in $newItemsIris.
    */
    public function assign(TaskList $taskList, $newItemsIris) {

        $newItemsIris = $this->rejectItemsFromOtherDays($taskList, $newItemsIris);

        $currentItems =  array_merge(array(), $taskList->getItems()->toArray());
        $currentTasks = array_merge(array(), $taskList->getTasks());

        // items that were removed in $newItems will be removed thanks to orphan removal
        $taskList->clear();

        foreach($newItemsIris as $position => $newItemIri) {
            $existingItem = array_filter(
                $currentItems,
                function (Item $item) use ($newItemIri) {
                    return $item->getItemIri($this->iriConverter) === $newItemIri;}
            );
            // update position
            if (count($existingItem) > 0) {
                $existingItem = array_shift($existingItem);
                $existingItem->setPosition($position);
                $taskList->addItem($existingItem);
            // items that were added to the tasklist
            } else {
                $taskOrTour = $this->iriConverter->getResourceFromIri($newItemIri);
                $item = new Item();
                $item->setPosition($position);
                if ($taskOrTour instanceof Tour) {
                    $item->setTour($taskOrTour);
                } else {
                    $item->setTask($taskOrTour);
                }
                $taskList->addItem($item);
            }
        }

        // Update tasks (i.e. CASCADE assignations information on task.assignedTo)
        // we need to iterate over all the tasks so we trigger EntityChangeSetProcessor - it doesn't seem that the more efficient : $qb = $this->entityManager->createQueryBuilder(->update(Task::class, 't') updates the code
        $newTasks = $taskList->getTasks();
        foreach ($currentTasks as $task) {
            // NB: use a strict in_array() and NOT array_search(), whose result
            // (index 0 for the first element) is falsy and would misclassify it.
            if (in_array($task, $newTasks, true)) {
                continue;
            }

            // A completed task (DONE/FAILED) must never be unassigned by a
            // set_items call that omits it: the work is already finished and
            // clients may legitimately not send completed tasks back (see #5249).
            // Preserve the assignment and, when possible, its place in the list.
            if ($task->isCompleted()) {
                $item = $this->findItemForTask($currentItems, $task);
                if (null !== $item) {
                    $item->setPosition($taskList->getItems()->count());
                    $taskList->addItem($item);
                }
                continue;
            }

            $task->unassign();
        }

        // Re-assign every task currently in the list (this includes the
        // completed tasks preserved above).
        foreach ($taskList->getTasks() as $task) {
            $task->assignTo($taskList->getCourier());
        }
    }

    /**
     * Put items on a list without disturbing the ones already there.
     *
     * This is the delta counterpart of `assign()`. The caller names what it
     * wants added or moved, and nothing else is touched, so a client working
     * from a stale read can no longer remove work it never knew about — the
     * property that makes the whole-list PUT unsafe.
     *
     * An item already held by another list is moved rather than duplicated,
     * in this same flush, so a drag from one courier to another cannot leave
     * the task on both or on neither.
     *
     * @param string[] $itemIris IRIs of tasks and tours
     * @param int|null $position where to insert them; appended when absent
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5372
     */
    public function addItems(TaskList $taskList, array $itemIris, ?int $position = null): void
    {
        // An item named twice is only looked up among the items already on the
        // list, so a task that is not on it yet would be filed once per mention.
        $itemIris = array_values(array_unique($itemIris));

        $itemIris = $this->rejectItemsFromOtherDays($taskList, $itemIris);

        if (0 === count($itemIris)) {
            return;
        }

        // An ordered snapshot to splice into. Positions are rewritten at the
        // end, so they stay dense however the list was ordered before.
        $ordered = $taskList->getItems()->toArray();
        usort($ordered, fn (Item $a, Item $b) => $a->getPosition() <=> $b->getPosition());

        $incoming = [];

        foreach ($itemIris as $itemIri) {
            $taskOrTour = $this->iriConverter->getResourceFromIri($itemIri);

            $existing = $this->findItemFor($ordered, $taskOrTour);

            if (null !== $existing) {
                // Already on this list: naming it again is a move, not an add.
                $ordered = array_values(array_filter($ordered, fn (Item $item) => $item !== $existing));
                $incoming[] = $existing;

                continue;
            }

            $incoming[] = $this->takeFromCurrentList($taskList, $taskOrTour);
        }

        $at = null === $position
            ? count($ordered)
            : max(0, min($position, count($ordered)));

        array_splice($ordered, $at, 0, $incoming);

        foreach ($ordered as $index => $item) {
            $item->setPosition($index);

            if ($item->getParent() !== $taskList) {
                $taskList->addItem($item);
            }
        }

        $taskList->sortItemsByPosition();

        // Cascade the assignment the way `assign()` does. For a task that came
        // from another courier this is also what takes it off their list, via
        // `EntityChangeSetProcessor`.
        foreach ($taskList->getTasks() as $task) {
            $task->assignTo($taskList->getCourier());
        }
    }

    /**
     * Rewrite the order of a list, and nothing else.
     *
     * The last whole-list write left, and the only one that is safe to keep:
     * it is refused outright if the set of items it names differs in any way
     * from what is on the list. A client whose board has drifted therefore
     * cannot express a removal here at all — it gets told its payload does not
     * describe this list, instead of silently unassigning the difference.
     *
     * @param string[] $itemIris every item on the list, in the wanted order
     *
     * @throws OrderChangesMembershipException if the payload adds, drops or
     *                                         repeats anything
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5372
     */
    public function reorder(TaskList $taskList, array $itemIris): void
    {
        $current = [];

        foreach ($taskList->getItems() as $item) {
            $current[$item->getItemIri($this->iriConverter)] = $item;
        }

        $submitted = array_values($itemIris);

        $dropped = array_values(array_diff(array_keys($current), $submitted));
        $added = array_values(array_diff($submitted, array_keys($current)));

        // The counts also catch a payload that repeats an item, and a list
        // holding the same task twice — which is corrupt, and not something to
        // renumber blindly.
        if (count($dropped) > 0 || count($added) > 0 || count($submitted) !== $taskList->getItems()->count()) {
            throw new OrderChangesMembershipException(sprintf(
                'This changes which items are on the list, which ordering does not do%s%s. '
                .'Use POST /api/task_lists/{id}/items and DELETE /api/task_lists/{id}/items/{type}/{itemId}.',
                count($added) > 0 ? sprintf('; not on the list: %s', implode(', ', $added)) : '',
                count($dropped) > 0 ? sprintf('; missing from the payload: %s', implode(', ', $dropped)) : ''
            ));
        }

        foreach ($submitted as $position => $itemIri) {
            $current[$itemIri]->setPosition($position);
        }

        $taskList->sortItemsByPosition();
    }

    /**
     * Take items off a list, naming them.
     *
     * The counterpart of `addItems()`, and the other half of what makes a
     * stale client harmless: removal stops being expressible by omission, so
     * saying nothing about a task can no longer unassign it.
     *
     * Scoped to this list on purpose. If a task has since moved to another
     * courier it is no longer an item here, and it is left alone rather than
     * being reached across and unassigned from whoever holds it now — which
     * is the same lost update in a different shape.
     *
     * Takes the whole batch because renumbering the survivors is the
     * expensive part: it writes every remaining row, so doing it once per
     * removal rather than once per batch had concurrent requests deadlocking
     * against each other on `task_list_item`.
     *
     * @param array<Task|Tour> $tasksAndTours
     *
     * @throws ItemBelongsToTourException if a task is on the list through a
     *                                    tour, which has to be changed as a tour
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5372
     */
    public function removeItems(TaskList $taskList, array $tasksAndTours): void
    {
        $ordered = $taskList->getItems()->toArray();
        usort($ordered, fn (Item $a, Item $b) => $a->getPosition() <=> $b->getPosition());

        $removed = [];

        foreach ($tasksAndTours as $taskOrTour) {
            $item = $this->findItemFor($ordered, $taskOrTour);

            if (null === $item) {
                if ($taskOrTour instanceof Task) {
                    $this->assertNotHeldByATour($ordered, $taskOrTour);
                }

                // Already gone, or never here. Nothing to do, and nothing to
                // report: a client asking twice, or asking about a task that
                // has moved on, is not an error.
                continue;
            }

            $taskList->getItems()->removeElement($item);
            $item->setParent(null);

            // Nothing syncs `assignedTo` back from the list, so a task left
            // assigned here would be assigned to a courier whose list it is
            // not on — the "invisible task" state that #874 and
            // `Version20260901090000` had to repair.
            foreach ($this->tasksOf($taskOrTour) as $task) {
                // Dragging a task into a tour of the same list takes its own
                // item off the list, but the task is still on it through the
                // tour: unassigning it leaves the courier with a task they
                // see and are refused to complete.
                if ($taskOrTour instanceof Task && $this->isHeldByATour($ordered, $task)) {
                    continue;
                }

                $task->unassign();
            }

            $removed[] = $item;
        }

        if (0 === count($removed)) {
            return;
        }

        $remaining = array_values(array_filter(
            $ordered,
            fn (Item $item) => !in_array($item, $removed, true)
        ));

        foreach ($remaining as $index => $item) {
            $item->setPosition($index);
        }
    }

    /**
     * @param Task|Tour $taskOrTour
     *
     * @throws ItemBelongsToTourException
     */
    public function removeItem(TaskList $taskList, $taskOrTour): void
    {
        $this->removeItems($taskList, [$taskOrTour]);
    }

    /**
     * A task on the list through a tour is not an item of the list, so there
     * is nothing here to remove. Silently doing nothing would read to the
     * dispatcher as the board ignoring them, so say what to do instead.
     *
     * @param Item[] $items
     */
    private function assertNotHeldByATour(array $items, Task $task): void
    {
        $tour = $this->findTourHolding($items, $task);

        if (!is_null($tour)) {
            throw new ItemBelongsToTourException(sprintf(
                'Task %d is on this list through tour %d; change the tour instead',
                $task->getId(),
                $tour->getId()
            ));
        }
    }

    private function isHeldByATour(array $items, Task $task): bool
    {
        return !is_null($this->findTourHolding($items, $task));
    }

    private function findTourHolding(array $items, Task $task): ?Tour
    {
        foreach ($items as $item) {
            $tour = $item->getTour();

            if (null === $tour) {
                continue;
            }

            if (in_array($task, $tour->getTasks(), true)) {
                return $tour;
            }
        }

        return null;
    }

    /**
     * The tasks a list item stands for: a tour brings all of its own.
     *
     * @param Task|Tour $taskOrTour
     *
     * @return Task[]
     */
    private function tasksOf($taskOrTour): array
    {
        return $taskOrTour instanceof Tour ? $taskOrTour->getTasks() : [$taskOrTour];
    }

    /**
     * An item for this task or tour, taken off whatever list currently holds
     * it so that it cannot end up on two.
     */
    private function takeFromCurrentList(TaskList $taskList, $taskOrTour): Item
    {
        if ($taskOrTour instanceof Tour) {
            // A tour travels as a single item, and nothing syncs its
            // membership from its tasks the way `EntityChangeSetProcessor`
            // does for a task. Re-parent the existing item rather than
            // deleting and recreating it: `task_list_item.tour_id` is unique,
            // and Doctrine writes inserts before deletes.
            $item = $taskOrTour->getTaskListItem();

            if (null !== $item) {
                return $item;
            }

            $item = new Item();
            $item->setTour($taskOrTour);

            return $item;
        }

        // `EntityChangeSetProcessor` takes the task off the previous courier's
        // list when `assignedTo` changes, but it sees no change when the task
        // merely moves between two days of the *same* courier, so that case is
        // handled here.
        $currentList = $this->entityManager->getRepository(TaskList::class)
            ->findTaskListContainingTask($taskOrTour, $taskList->getCourier());

        if (null !== $currentList && $currentList !== $taskList) {
            $currentList->removeTask($taskOrTour);
        }

        $item = new Item();
        $item->setTask($taskOrTour);

        return $item;
    }

    /**
     * The item on this list standing for a given task or tour, if any.
     *
     * @param Item[] $items
     */
    private function findItemFor(array $items, $taskOrTour): ?Item
    {
        foreach ($items as $item) {
            if ($taskOrTour instanceof Tour) {
                if ($item->getTour() === $taskOrTour) {
                    return $item;
                }

                continue;
            }

            if ($item->getTask() === $taskOrTour) {
                return $item;
            }
        }

        return null;
    }

    /**
     * A task list is a courier's planning for one specific day, so an item may
     * only be filed on it if the task can actually be carried out that day:
     * the list's date must fall inside the task's [doneAfter, doneBefore]
     * window. This is the same rule the API applies when listing the tasks of
     * a day, @see \AppBundle\Api\Filter\TaskDateFilter.
     *
     * A client that is out of sync (a dispatch screen left on another day, say)
     * can otherwise file tomorrow's task on today's list. The task then has
     * `assignedTo` set but no item on the list of the day it shows up on, and
     * vanishes from the dispatch board altogether: it counts as neither
     * unassigned nor part of any visible task list, and the only way to find it
     * is the search box.
     *
     * Such items are dropped rather than rejected outright, so the rest of the
     * assignment still goes through: the task simply stays unassigned, visible
     * on the board for its own day, instead of disappearing. The warning is
     * there to identify the client that sent it.
     */
    private function rejectItemsFromOtherDays(TaskList $taskList, array $newItemsIris): array
    {
        $date = $taskList->getDate()->format('Y-m-d');

        return array_values(array_filter($newItemsIris, function ($newItemIri) use ($taskList, $date) {

            try {
                $taskOrTour = $this->iriConverter->getResourceFromIri($newItemIri);
            } catch (ItemNotFoundException $e) {
                // The item is gone. A board left open while someone else
                // deleted a task still holds its IRI, and drags it. Dropping
                // it is the same answer as for a task from another day: the
                // rest of the gesture goes through, and the client finds out
                // what happened the next time it loads.
                $this->logger->warning(sprintf(
                    'Skipping %s on %s\'s task list for %s: no such item',
                    $newItemIri,
                    $taskList->getCourier()->getUsername(),
                    $date
                ));

                return false;
            }

            // Tours carry their own date; only tasks are checked here.
            if (!$taskOrTour instanceof Task) {
                return true;
            }

            if ($this->isOnDate($taskOrTour, $date)) {
                return true;
            }

            $this->logger->warning(sprintf(
                'Skipping task %s [%s -> %s] on %s\'s task list for %s: it cannot be carried out that day',
                $newItemIri,
                $taskOrTour->getAfter()->format('Y-m-d'),
                $taskOrTour->getBefore()->format('Y-m-d'),
                $taskList->getCourier()->getUsername(),
                $date
            ));

            return false;
        }));
    }

    /**
     * Can $task be carried out on $date (Y-m-d)? A task with an open-ended
     * window belongs to no day in particular, and is left alone.
     */
    private function isOnDate(Task $task, string $date): bool
    {
        $after = $task->getAfter();
        $before = $task->getBefore();

        if (null === $after || null === $before) {
            return true;
        }

        return $date >= $after->format('Y-m-d') && $date <= $before->format('Y-m-d');
    }

    /**
     * Find, among a list of items, the one directly pointing to the given task
     * (i.e. not a task nested inside a tour).
     */
    private function findItemForTask(array $items, Task $task): ?Item
    {
        foreach ($items as $item) {
            if ($item->getTask() === $task) {
                return $item;
            }
        }

        return null;
    }
}
