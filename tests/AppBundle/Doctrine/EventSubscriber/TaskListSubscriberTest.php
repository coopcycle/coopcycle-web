<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Doctrine\EventSubscriber\TaskListSubscriber;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Entity\TaskListRepository;
use AppBundle\Service\RoutingInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// Avoid error "Returning by reference not supported" with Prophecy
class TaskListSubscriberUnitOfWork
{
    public function getScheduledEntityInsertions()
    {}

    public function getScheduledEntityUpdates()
    {}

    public function getScheduledEntityDeletions()
    {}

    public function isInIdentityMap($entity)
    {}
}

class TaskListSubscriberTest extends TestCase
{
    use ProphecyTrait;

    private function createTask(float $latitude, float $longitude): Task
    {
        $address = new Address();
        $address->setGeo(new GeoCoordinates($latitude, $longitude));

        $task = new Task();
        $task->setAddress($address);

        return $task;
    }

    private function createItem(Task $task, int $position): Item
    {
        $item = new Item();
        $item->setTask($task);
        $item->setPosition($position);

        return $item;
    }

    public function testOnFlushRoutesItemsInPositionOrderAfterReorder(): void
    {
        // SET UP THE LIST, AS LOADED FROM THE DATABASE
        $taskA = $this->createTask(48.856613, 2.352222);
        $taskB = $this->createTask(48.864716, 2.349014);
        $taskC = $this->createTask(48.873792, 2.295028);

        $itemA = $this->createItem($taskA, 0);
        $itemB = $this->createItem($taskB, 1);
        $itemC = $this->createItem($taskC, 2);

        $taskList = new TaskList();
        $taskList->addItem($itemA);
        $taskList->addItem($itemB);
        $taskList->addItem($itemC);

        // REORDER THE WAY TaskListManager::reorder() DOES: B, C, A
        // Only the positions change, the collection stays A, B, C
        $itemB->setPosition(0);
        $itemC->setPosition(1);
        $itemA->setPosition(2);

        // PROPHESIZE THE FLUSH
        $unitOfWork = $this->prophesize(TaskListSubscriberUnitOfWork::class);
        $unitOfWork->getScheduledEntityInsertions()->willReturn([]);
        $unitOfWork->getScheduledEntityUpdates()->willReturn([$itemA, $itemB, $itemC]);
        $unitOfWork->getScheduledEntityDeletions()->willReturn([]);
        $unitOfWork->isInIdentityMap($taskList)->willReturn(false);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getUnitOfWork()->willReturn($unitOfWork->reveal());

        $expected = [
            $taskB->getAddress()->getGeo(),
            $taskC->getAddress()->getGeo(),
            $taskA->getAddress()->getGeo(),
        ];

        $routing = $this->prophesize(RoutingInterface::class);
        $routing->getDistance(...$expected)->willReturn(4200)->shouldBeCalledOnce();
        $routing->getDuration(...$expected)->willReturn(900)->shouldBeCalledOnce();
        $routing->getPolyline(...$expected)->willReturn('bca')->shouldBeCalledOnce();

        $subscriber = new TaskListSubscriber(
            $this->prophesize(MessageBusInterface::class)->reveal(),
            $this->prophesize(TranslatorInterface::class)->reveal(),
            $routing->reveal(),
            $this->prophesize(TaskListRepository::class)->reveal(),
            new NullLogger()
        );

        $subscriber->onFlush(new OnFlushEventArgs($entityManager->reveal()));

        $this->assertEquals(4200, $taskList->getDistance());
        $this->assertEquals(900, $taskList->getDuration());
        $this->assertEquals('bca', $taskList->getPolyline());
    }
}
