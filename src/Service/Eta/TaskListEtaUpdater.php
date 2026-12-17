<?php

declare(strict_types=1);

namespace AppBundle\Service\Eta;

use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Exception\RoutingUnavailableException;
use AppBundle\Service\Tile38Helper;
use Psr\Log\LoggerInterface;

/**
 * Sets `Task.eta` on the tasks a courier has left to do in their task list.
 *
 * The route starts from where the courier is now, as last sent by the app,
 * or else from the warehouse of the list's vehicle, or else at the first task.
 * When the routing engine is down, the ETAs are left as they were.
 */
class TaskListEtaUpdater
{
    public function __construct(
        private readonly EtaCalculator $etaCalculator,
        private readonly Tile38Helper $tile38Helper,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<int,Task> the tasks whose ETA changed
     */
    public function update(TaskList $taskList, \DateTimeImmutable $now): array
    {
        $tasks = array_values(array_filter(
            $this->getOrderedTasks($taskList),
            fn(Task $task) => in_array($task->getStatus(), [Task::STATUS_TODO, Task::STATUS_DOING], true)
        ));

        if (empty($tasks)) {
            return [];
        }

        try {
            $etas = $this->etaCalculator->calculate($tasks, $this->findOrigin($taskList, $now), $now);
        } catch (RoutingUnavailableException $e) {
            $this->logger->warning(
                sprintf('Could not compute ETAs, keeping the previous ones: %s', $e->getMessage()),
                ['task_list_id' => $taskList->getId(), 'courier' => $taskList->getCourier()->getUsername()]
            );

            return [];
        }

        // Only touch the tasks whose ETA moved, the others need no UPDATE
        $changed = array_values(array_filter(
            array_keys($tasks),
            fn(int $i) => $tasks[$i]->getEta()?->getTimestamp() !== $etas[$i]->getTimestamp()
        ));

        foreach ($changed as $i) {
            $tasks[$i]->setEta(\DateTime::createFromImmutable($etas[$i]));
        }

        return array_map(fn(int $i) => $tasks[$i], $changed);
    }

    /**
     * `TaskList::getTasks()` follows the collection, which is in position order
     * when loaded, but not after `TaskListManager::reorder()` has renumbered
     * the items in the same flush.
     *
     * @return array<int,Task>
     */
    private function getOrderedTasks(TaskList $taskList): array
    {
        $items = $taskList->getItems()->toArray();
        usort($items, fn(Item $a, Item $b) => $a->getPosition() <=> $b->getPosition());

        return array_merge(...array_map(
            fn(Item $item) => is_null($item->getTask()) ? $item->getTour()->getTasks() : [$item->getTask()],
            $items
        ));
    }

    private function findOrigin(TaskList $taskList, \DateTimeImmutable $now): ?GeoCoordinates
    {
        // Where the courier is now only matters for today's route
        if ($taskList->getDate()->format('Y-m-d') === $now->format('Y-m-d')) {
            $position = $this->findCourierPosition($taskList);
            if (!is_null($position)) {
                return $position;
            }
        }

        return $taskList->getVehicle()?->getWarehouse()?->getAddress()?->getGeo();
    }

    /**
     * Tile38 holds the last position the courier's app sent, for 30 minutes:
     * an older one says nothing about where the courier is.
     */
    private function findCourierPosition(TaskList $taskList): ?GeoCoordinates
    {
        $username = $taskList->getCourier()->getUsername();

        try {
            $point = $this->tile38Helper->getLastLocationByUsername($username);
        } catch (\RedisException $e) {
            $this->logger->warning(
                sprintf('Could not read the courier position from Tile38: %s', $e->getMessage()),
                ['task_list_id' => $taskList->getId(), 'courier' => $username]
            );

            return null;
        }

        if (empty($point['coordinates'])) {
            return null;
        }

        // Warning: format is lng,lat
        [$longitude, $latitude] = $point['coordinates'];

        return new GeoCoordinates($latitude, $longitude);
    }
}
