<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use PHPUnit\Framework\TestCase;

class SubcontractTest extends TestCase
{
    public function testItsTasksPointAtIt(): void
    {
        $delivery = Delivery::create();
        $subcontract = $this->createSubcontract($delivery);

        $this->assertSame($subcontract, $delivery->getPickup()->getSubcontract());
        $this->assertSame($subcontract, $delivery->getDropoff()->getSubcontract());
        $this->assertTrue($subcontract->isPending());
        $this->assertFalse($subcontract->isReceived());
    }

    public function testAcceptingKeepsTheTasks(): void
    {
        $delivery = Delivery::create();
        $subcontract = $this->createSubcontract($delivery);

        $subcontract->received(42);
        $subcontract->accept(new \DateTimeImmutable('2026-12-07 09:10:00'));

        $this->assertSame(SubcontractState::ACCEPTED, $subcontract->getState());
        $this->assertSame(42, $subcontract->getRemoteId());
        $this->assertSame($subcontract, $delivery->getDropoff()->getSubcontract());
    }

    /**
     * @dataProvider takeBackProvider
     */
    public function testTheTasksComeBack(callable $takeBack, SubcontractState $state): void
    {
        $delivery = Delivery::create();
        $subcontract = $this->createSubcontract($delivery);

        $takeBack($subcontract);

        $this->assertSame($state, $subcontract->getState());
        $this->assertTrue($state->isFinal());
        $this->assertNull($delivery->getPickup()->getSubcontract());
        $this->assertNull($delivery->getDropoff()->getSubcontract());
    }

    public function takeBackProvider(): array
    {
        return [
            'rejected' => [fn(Subcontract $s) => $s->reject('No courier left', new \DateTimeImmutable()), SubcontractState::REJECTED],
            'expired' => [fn(Subcontract $s) => $s->expire(), SubcontractState::EXPIRED],
            'withdrawn' => [fn(Subcontract $s) => $s->withdraw(), SubcontractState::WITHDRAWN],
            'released' => [fn(Subcontract $s) => $this->accepted($s)->release('Courier sick'), SubcontractState::RELEASED],
            'unreachable' => [fn(Subcontract $s) => $s->unreachable('HTTP 401'), SubcontractState::UNREACHABLE],
        ];
    }

    public function testDispatchersKnowTheDeliveryByItsOrderNumber(): void
    {
        $order = new Order();
        $order->setNumber('16A');

        $delivery = Delivery::create();
        $delivery->setOrder($order);

        $this->assertSame('16A', $this->createSubcontract($delivery)->getDeliveryNumber());
    }

    public function testADeliveryWithoutOrderIsKnownByItsId(): void
    {
        $delivery = Delivery::create();
        (new \ReflectionProperty(Delivery::class, 'id'))->setValue($delivery, 1211);

        $this->assertSame('#1211', $this->createSubcontract($delivery)->getDeliveryNumber());
    }

    public function testOnlyAPendingSubcontractChanges(): void
    {
        $subcontract = $this->createSubcontract(Delivery::create());
        $subcontract->expire();

        $this->expectException(\LogicException::class);

        $subcontract->accept(new \DateTimeImmutable());
    }

    public function testCompletesOnceEveryTaskIsDone(): void
    {
        $delivery = Delivery::create();
        $subcontract = $this->accepted($this->createSubcontract($delivery));

        $delivery->getPickup()->setStatus(Task::STATUS_DONE);
        $this->assertFalse($subcontract->isDone());

        $delivery->getDropoff()->setStatus(Task::STATUS_DONE);
        $this->assertTrue($subcontract->isDone());

        $subcontract->complete();

        // Done by the subcontractor: the tasks still show it
        $this->assertSame(SubcontractState::COMPLETED, $subcontract->getState());
        $this->assertSame($subcontract, $delivery->getDropoff()->getSubcontract());
    }

    public function testAFailedTaskIsNotDone(): void
    {
        $delivery = Delivery::create();
        $subcontract = $this->accepted($this->createSubcontract($delivery));

        $delivery->getPickup()->setStatus(Task::STATUS_DONE);
        $delivery->getDropoff()->setStatus(Task::STATUS_FAILED);
        $subcontract->fail();

        $this->assertFalse($subcontract->isDone());
        $this->assertSame(SubcontractState::FAILED, $subcontract->getState());
        $this->assertSame($subcontract, $delivery->getDropoff()->getSubcontract());
    }

    public function testOnlyAnAcceptedSubcontractIsReleased(): void
    {
        $subcontract = $this->createSubcontract(Delivery::create());

        $this->expectException(\LogicException::class);

        $subcontract->release('Courier sick');
    }

    private function accepted(Subcontract $subcontract): Subcontract
    {
        $subcontract->accept(new \DateTimeImmutable('2026-12-07 09:10:00'));

        return $subcontract;
    }

    private function createSubcontract(Delivery $delivery): Subcontract
    {
        return Subcontract::create(
            (new Subcontractor())->setName('Coop B'),
            $delivery,
            array_values($delivery->getTasks()),
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07 09:30:00'),
        );
    }
}
