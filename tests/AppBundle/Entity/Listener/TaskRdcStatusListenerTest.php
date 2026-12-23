<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Listener;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Listener\TaskRdcStatusListener;
use AppBundle\Entity\Store;
use AppBundle\Entity\Task;
use AppBundle\Message\RdcDropoffStatusUpdateMessage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class TaskRdcStatusListenerTest extends TestCase
{
    public function testReportsWhenOurSubcontractorDidIt(): void
    {
        $store = new Store();
        $store->setRdcConnectionId('rdc');
        $delivery = Delivery::create();
        $delivery->setStore($store);
        $dropoff = $delivery->getDropoff();
        (new \ReflectionProperty(Task::class, 'id'))->setValue($dropoff, 2);
        $dropoff->setHappenedAt(new \DateTime('2026-12-07T10:20:00+01:00'));

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getEntityChangeSet')->willReturn(['status' => [Task::STATUS_DOING, Task::STATUS_DONE]]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getUnitOfWork')->willReturn($uow);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->once())->method('dispatch')->with($this->callback(
            fn (RdcDropoffStatusUpdateMessage $message): bool => $message->actionTime == new \DateTimeImmutable('2026-12-07T10:20:00+01:00')
        ))->willReturnCallback(fn (object $message): Envelope => new Envelope($message));

        (new TaskRdcStatusListener($bus, $entityManager, true))->postUpdate($dropoff, new PostUpdateEventArgs($dropoff, $entityManager));
    }
}
