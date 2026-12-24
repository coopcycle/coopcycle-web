<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service;

use ApiPlatform\Api\IriConverterInterface;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Entity\User;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\TaskListManager;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The order of a list loaded from the database, as seen in the same request
 * once `TaskListManager` has changed it, and after the flush.
 */
class TaskListManagerFunctionalTest extends KernelTestCase
{
    use ProphecyTrait;

    private ?EntityManagerInterface $entityManager;
    private TaskListManager $taskListManager;
    private IriConverterInterface $iriConverter;

    public function setUp(): void
    {
        // SET UP SYMFONY
        parent::setUp();
        self::bootKernel();

        // STUB ROUTING, before anything uses it
        $routing = $this->prophesize(RoutingInterface::class);
        $routing->getDistance(Argument::cetera())->willReturn(1000);
        $routing->getDuration(Argument::cetera())->willReturn(600);
        $routing->getPolyline(Argument::cetera())->willReturn('');
        $routing->route(Argument::cetera())->will(fn(array $coordinates) => ['routes' => [[
            'legs' => array_fill(0, count($coordinates) - 1, ['distance' => 1000, 'duration' => 600]),
        ]]]);
        self::getContainer()->set('routing_service', $routing->reveal());

        // LOAD FROM CONTAINER & PURGE
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->taskListManager = self::getContainer()->get(TaskListManager::class);
        $this->iriConverter = self::getContainer()->get(IriConverterInterface::class);
        (new ORMPurger($this->entityManager))->purge();
    }

    public function tearDown(): void
    {
        parent::tearDown();

        $this->entityManager->close();
        $this->entityManager = null;
    }

    private function createTask(string $streetAddress): Task
    {
        $address = new Address();
        $address->setStreetAddress($streetAddress);
        $address->setGeo(new GeoCoordinates(48.8532461, 2.3681042));

        $task = new Task();
        $task->setAddress($address);
        $task->setAfter(new \DateTime('2026-12-04 08:00:00'));
        $task->setBefore(new \DateTime('2026-12-04 12:00:00'));

        return $task;
    }

    /**
     * Assigns A, B and C, then reloads the list, so that its items come from
     * the database the way they do in a request.
     *
     * @return array{TaskList,array<string,string>} the list, and each task's IRI by street address
     */
    private function loadListOfThreeTasks(): array
    {
        /** @var User $courier */
        $courier = self::getContainer()->get(UserManipulator::class)
            ->create('bob', '123456', 'bob@demo.coopcycle.org', true, false);

        $taskList = new TaskList();
        $taskList->setCourier($courier);
        $taskList->setDate(new \DateTime('2026-12-04'));
        $this->entityManager->persist($taskList);
        $this->entityManager->flush();

        foreach (['A', 'B', 'C'] as $streetAddress) {
            $task = $this->createTask($streetAddress);
            $this->entityManager->persist($task);
            $taskList->appendTask($task);
        }
        $this->entityManager->flush();

        $iris = [];
        foreach ($taskList->getTasks() as $task) {
            $iris[$task->getAddress()->getStreetAddress()] = $this->iriConverter->getIriFromResource($task);
        }

        $id = $taskList->getId();
        $this->entityManager->clear();

        return [$this->entityManager->find(TaskList::class, $id), $iris];
    }

    /**
     * @return array<int,string>
     */
    private function streetAddresses(TaskList $taskList): array
    {
        return array_map(fn(Task $task) => $task->getAddress()->getStreetAddress(), $taskList->getTasks());
    }

    /**
     * @return array<int,string> the order as stored in the database
     */
    private function storedStreetAddresses(TaskList $taskList): array
    {
        $id = $taskList->getId();
        $this->entityManager->clear();

        return $this->streetAddresses($this->entityManager->find(TaskList::class, $id));
    }

    public function testReorderLeavesTheItemsInTheNewOrder(): void
    {
        [$taskList, $iris] = $this->loadListOfThreeTasks();

        $this->taskListManager->reorder($taskList, [$iris['B'], $iris['C'], $iris['A']]);

        $this->assertSame(['B', 'C', 'A'], $this->streetAddresses($taskList));
        $this->assertSame([0, 1, 2], array_map(fn(Item $item) => $item->getPosition(), $taskList->getItems()->toArray()));

        $this->entityManager->flush();

        // The items are put back in the collection, so none of them is removed as an orphan
        $this->assertSame(['B', 'C', 'A'], $this->storedStreetAddresses($taskList));
    }

    public function testAddItemsLeavesAMovedItemInItsNewPlace(): void
    {
        [$taskList, $iris] = $this->loadListOfThreeTasks();

        $this->taskListManager->addItems($taskList, [$iris['C']], 0);

        $this->assertSame(['C', 'A', 'B'], $this->streetAddresses($taskList));

        $this->entityManager->flush();

        $this->assertSame(['C', 'A', 'B'], $this->storedStreetAddresses($taskList));
    }

    public function testAddItemsLeavesANewItemInItsPlace(): void
    {
        [$taskList, $iris] = $this->loadListOfThreeTasks();

        $task = $this->createTask('D');
        $this->entityManager->persist($task);
        $this->entityManager->flush();

        $this->taskListManager->addItems($taskList, [$this->iriConverter->getIriFromResource($task)], 1);

        $this->assertSame(['A', 'D', 'B', 'C'], $this->streetAddresses($taskList));

        $this->entityManager->flush();

        $this->assertSame(['A', 'D', 'B', 'C'], $this->storedStreetAddresses($taskList));
    }
}
