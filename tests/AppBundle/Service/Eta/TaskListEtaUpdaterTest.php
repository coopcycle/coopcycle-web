<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Eta;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Entity\User;
use AppBundle\Service\Eta\EtaCalculator;
use AppBundle\Service\Eta\TaskListEtaUpdater;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Tile38Helper;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\LoggerInterface;

class TaskListEtaUpdaterTest extends TestCase
{
    use ProphecyTrait;

    private $routing;
    private $tile38Helper;
    private $logger;

    public function setUp(): void
    {
        // PROPHESIZE
        $this->routing = $this->prophesize(RoutingInterface::class);
        $this->tile38Helper = $this->prophesize(Tile38Helper::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
    }

    private function createUpdater(): TaskListEtaUpdater
    {
        return new TaskListEtaUpdater(
            new EtaCalculator($this->routing->reveal()),
            $this->tile38Helper->reveal(),
            $this->logger->reveal()
        );
    }

    private function createTask(GeoCoordinates $geo, string $status = Task::STATUS_TODO): Task
    {
        $address = new Address();
        $address->setGeo($geo);

        $task = new Task();
        $task->setAddress($address);
        $task->setAfter(new \DateTime('2026-12-04 08:00:00'));
        $task->setBefore(new \DateTime('2026-12-04 12:00:00'));
        $task->setStatus($status);

        return $task;
    }

    /**
     * @param array<int,Task> $tasks
     */
    private function createTaskList(string $date, array $tasks): TaskList
    {
        $courier = new User();
        $courier->setUsername('bob');

        $taskList = new TaskList();
        $taskList->setCourier($courier);
        $taskList->setDate(new \DateTime($date));

        foreach ($tasks as $position => $task) {
            $item = new Item();
            $item->setTask($task);
            $item->setPosition($position);
            $taskList->addItem($item);
        }

        return $taskList;
    }

    /**
     * @param array<int,int|float> $durations
     */
    private function createRouteResponse(array $durations): array
    {
        return [
            'code' => 'Ok',
            'routes' => [
                [
                    'duration' => array_sum($durations),
                    'legs' => array_map(fn(int|float $duration) => ['duration' => $duration], $durations),
                ],
            ],
        ];
    }

    public function testRouteStartsFromCourierPositionAndSkipsCompletedTasks(): void
    {
        $doneGeo = new GeoCoordinates(48.8500, 2.3400);
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);

        $done = $this->createTask($doneGeo, Task::STATUS_DONE);
        $pickup = $this->createTask($pickupGeo, Task::STATUS_DOING);
        $dropoff = $this->createTask($dropoffGeo);

        $taskList = $this->createTaskList('2026-12-04', [$done, $pickup, $dropoff]);

        // Tile38 answers lng,lat
        $this->tile38Helper->getLastLocationByUsername('bob')
            ->willReturn(['type' => 'Point', 'coordinates' => [2.3522, 48.8566, 1796374800]]);

        $this->routing->route(new GeoCoordinates(48.8566, 2.3522), $pickupGeo, $dropoffGeo)
            ->willReturn($this->createRouteResponse([300, 600]));

        $changed = $this->createUpdater()->update($taskList, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertSame([$pickup, $dropoff], $changed);
        $this->assertNull($done->getEta());
        $this->assertEquals(new \DateTime('2026-12-04 09:05:00'), $pickup->getEta());
        $this->assertEquals(new \DateTime('2026-12-04 09:15:00'), $dropoff->getEta());
    }

    public function testTasksFollowItemPositionsNotCollectionOrder(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);

        $pickup = $this->createTask($pickupGeo);
        $dropoff = $this->createTask($dropoffGeo);

        $taskList = $this->createTaskList('2026-12-04', [$pickup, $dropoff]);

        // What TaskListManager::reorder() does: renumber, without moving the items
        [$first, $second] = $taskList->getItems()->toArray();
        $first->setPosition(1);
        $second->setPosition(0);

        $this->tile38Helper->getLastLocationByUsername('bob')->willReturn(null);

        $this->routing->route($dropoffGeo, $pickupGeo)
            ->willReturn($this->createRouteResponse([600]));

        $this->createUpdater()->update($taskList, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertEquals(new \DateTime('2026-12-04 09:00:00'), $dropoff->getEta());
        $this->assertEquals(new \DateTime('2026-12-04 09:10:00'), $pickup->getEta());
    }

    public function testCourierPositionIsIgnoredForAnotherDay(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);

        $pickup = $this->createTask($pickupGeo);
        $pickup->setAfter(new \DateTime('2026-12-05 08:00:00'));
        $pickup->setBefore(new \DateTime('2026-12-05 12:00:00'));

        $taskList = $this->createTaskList('2026-12-05', [$pickup]);

        $this->tile38Helper->getLastLocationByUsername(Argument::any())->shouldNotBeCalled();
        $this->routing->route(Argument::cetera())->shouldNotBeCalled();

        $this->createUpdater()->update($taskList, new \DateTimeImmutable('2026-12-04 18:00:00'));

        $this->assertEquals(new \DateTime('2026-12-05 08:00:00'), $pickup->getEta());
    }

    public function testUnchangedEtasAreNotReturned(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);

        $pickup = $this->createTask($pickupGeo);
        $pickup->setEta(new \DateTime('2026-12-04 09:00:00'));

        $taskList = $this->createTaskList('2026-12-04', [$pickup]);

        $this->tile38Helper->getLastLocationByUsername('bob')->willReturn(null);

        $changed = $this->createUpdater()->update($taskList, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertSame([], $changed);
    }

    public function testRoutingUnavailableKeepsPreviousEtasAndLogs(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);

        $pickup = $this->createTask($pickupGeo);
        $pickup->setEta(new \DateTime('2026-12-04 09:05:00'));
        $dropoff = $this->createTask($dropoffGeo);

        $taskList = $this->createTaskList('2026-12-04', [$pickup, $dropoff]);

        $this->tile38Helper->getLastLocationByUsername('bob')
            ->willReturn(['type' => 'Point', 'coordinates' => [2.3522, 48.8566, 1796374800]]);

        $this->routing->route(Argument::cetera())
            ->willThrow(new \RuntimeException('Connection refused'));

        $this->logger
            ->warning(
                'Could not compute ETAs, keeping the previous ones: Routing failed for 3 stops: Connection refused',
                ['task_list_id' => null, 'courier' => 'bob']
            )
            ->shouldBeCalledOnce();

        $changed = $this->createUpdater()->update($taskList, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertSame([], $changed);
        $this->assertEquals(new \DateTime('2026-12-04 09:05:00'), $pickup->getEta());
        $this->assertNull($dropoff->getEta());
    }

    public function testTile38UnavailableFallsBackToFirstTask(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);

        $pickup = $this->createTask($pickupGeo);

        $taskList = $this->createTaskList('2026-12-04', [$pickup]);

        $this->tile38Helper->getLastLocationByUsername('bob')
            ->willThrow(new \RedisException('Connection lost'));

        $this->logger
            ->warning(
                'Could not read the courier position from Tile38: Connection lost',
                ['task_list_id' => null, 'courier' => 'bob']
            )
            ->shouldBeCalledOnce();

        $this->routing->route(Argument::cetera())->shouldNotBeCalled();

        $this->createUpdater()->update($taskList, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertEquals(new \DateTime('2026-12-04 09:00:00'), $pickup->getEta());
    }
}
