<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\User;
use AppBundle\Service\RoutingInterface;
use Carbon\Carbon;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The ETAs as they come out of a real flush: assign, reorder, complete, unassign.
 *
 * The routing service is stubbed, every leg takes 10 minutes, so an ETA can be
 * read as "now + 10 minutes per leg". The courier has no position in Tile38,
 * so the route starts at the first task.
 */
class TaskEtaSubscriberFunctionalTest extends KernelTestCase
{
    use ProphecyTrait;

    private ?EntityManagerInterface $entityManager;
    private $routing;
    private bool $routingIsDown = false;

    public function setUp(): void
    {
        // SET UP SYMFONY
        parent::setUp();
        self::bootKernel();

        // STUB ROUTING, before anything uses it
        $this->routing = $this->prophesize(RoutingInterface::class);
        $this->routing->route(Argument::cetera())->will(function (array $coordinates) {
            return ['routes' => [['legs' => array_fill(0, count($coordinates) - 1, ['duration' => 600])]]];
        });
        $this->routing->getDistance(Argument::cetera())->willReturn(1000);
        $this->routing->getDuration(Argument::cetera())->willReturn(600);
        $this->routing->getPolyline(Argument::cetera())->willReturn('');
        self::getContainer()->set('routing_service', $this->routing->reveal());

        // LOAD FROM CONTAINER & PURGE
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new ORMPurger($this->entityManager))->purge();

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:00:00'));
    }

    public function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();

        $this->entityManager->close();
        $this->entityManager = null;
    }

    private function createTask(float $latitude, float $longitude): Task
    {
        $address = new Address();
        $address->setStreetAddress('Paris');
        $address->setGeo(new GeoCoordinates($latitude, $longitude));

        $task = new Task();
        $task->setAddress($address);
        $task->setAfter(new \DateTime('2026-12-04 08:00:00'));
        $task->setBefore(new \DateTime('2026-12-04 12:00:00'));

        return $task;
    }

    /**
     * @return array{TaskList,array<int,Task>}
     */
    private function assignThreeTasks(): array
    {
        /** @var User $courier */
        $courier = self::getContainer()->get(UserManipulator::class)
            ->create('bob', '123456', 'bob@demo.coopcycle.org', true, false);

        $tasks = [
            $this->createTask(48.8532461, 2.3681042),
            $this->createTask(48.846656, 2.369052),
            $this->createTask(48.867598, 2.362811),
        ];

        // The list exists before the tasks are assigned, or TaskSubscriber creates another one
        $taskList = new TaskList();
        $taskList->setCourier($courier);
        $taskList->setDate(new \DateTime('2026-12-04'));
        $this->entityManager->persist($taskList);
        $this->entityManager->flush();

        foreach ($tasks as $task) {
            $this->entityManager->persist($task);
            $taskList->appendTask($task);
        }
        $this->entityManager->flush();

        return [$taskList, $tasks];
    }

    /**
     * @param array<int,Task> $tasks
     *
     * @return array<int,string|null> the ETAs as stored in the database
     */
    private function storedEtas(array $tasks): array
    {
        $ids = array_map(fn(Task $task) => $task->getId(), $tasks);
        $this->entityManager->clear();

        return array_map(
            fn(int $id) => $this->entityManager->find(Task::class, $id)->getEta()?->format('H:i'),
            $ids
        );
    }

    public function testAssignedTasksGetEtas(): void
    {
        [, $tasks] = $this->assignThreeTasks();

        $this->assertSame(['09:00', '09:10', '09:20'], $this->storedEtas($tasks));
    }

    public function testReorderedListGetsNewEtas(): void
    {
        [$taskList, $tasks] = $this->assignThreeTasks();

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:01:00'));

        // What TaskListManager::reorder() does: renumber the items
        $positions = [2, 0, 1];
        foreach ($taskList->getItems() as $index => $item) {
            $item->setPosition($positions[$index]);
        }
        $this->entityManager->flush();

        $this->assertSame(['09:21', '09:01', '09:11'], $this->storedEtas($tasks));
    }

    public function testCompletedTaskMovesTheRestOfTheRoute(): void
    {
        [, $tasks] = $this->assignThreeTasks();

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:30:00'));

        $tasks[0]->setStatus(Task::STATUS_DONE);
        $this->entityManager->flush();

        // The done task keeps the ETA it had
        $this->assertSame(['09:00', '09:30', '09:40'], $this->storedEtas($tasks));
    }

    public function testUnassignedTaskLosesItsEta(): void
    {
        [, $tasks] = $this->assignThreeTasks();

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:05:00'));

        $tasks[1]->unassign();
        $this->entityManager->flush();

        $this->assertSame(['09:05', null, '09:15'], $this->storedEtas($tasks));
    }

    public function testRoutingDownKeepsEtasAndTheFlushGoesThrough(): void
    {
        [, $tasks] = $this->assignThreeTasks();

        $this->routing->route(Argument::cetera())->willThrow(new \RuntimeException('Connection refused'));

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:30:00'));

        $tasks[0]->setStatus(Task::STATUS_DONE);
        $this->entityManager->flush();

        $this->assertSame(['09:00', '09:10', '09:20'], $this->storedEtas($tasks));
        $this->assertSame(Task::STATUS_DONE, $this->entityManager->find(Task::class, $tasks[0]->getId())->getStatus());
    }
}
