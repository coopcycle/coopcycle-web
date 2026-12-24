<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Edifact\EDIFACTMessage;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use AppBundle\Service\Subcontracting\Exception\DeliveryNotRetryableException;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use AppBundle\Service\TaskManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class DeliveryRetrierTest extends TestCase
{
    private const NOW = '2026-12-08 09:00:00';

    private TaskManager&MockObject $taskManager;
    private DeliveryRetrier $retrier;
    private Store $store;

    protected function setUp(): void
    {
        $this->taskManager = $this->createMock(TaskManager::class);

        $requestPayloadBuilder = $this->createMock(RequestPayloadBuilder::class);
        $requestPayloadBuilder->method('getBarcodes')
            ->willReturnCallback(fn(Task $task): array => [sprintf('LABEL-%d', $task->getId())]);

        $this->retrier = new DeliveryRetrier(
            $this->taskManager,
            $requestPayloadBuilder,
            $this->createMock(EntityManagerInterface::class),
            new NullLogger(),
        );
        $this->store = new Store();
    }

    public function testAFailedDropoffIsDoneAgainOnTheNextDay(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_DONE, Task::STATUS_FAILED, Task::STATUS_TODO]);

        $draft = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));

        // The subcontractor still has the other dropoff to do
        $this->assertCount(2, $draft->getTasks());
        $this->assertSame($failed->getTasks()[1]->getAddress(), $draft->getDropoff()->getAddress());
        $this->assertSame($this->store, $draft->getStore());

        // Same hours, and the failed delivery keeps its dates
        $this->assertEquals(new \DateTime('2026-12-08 10:00:00'), $draft->getPickup()->getDoneAfter());
        $this->assertEquals(new \DateTime('2026-12-08 13:00:00'), $draft->getDropoff()->getDoneBefore());
        $this->assertEquals(new \DateTime('2026-12-07 13:00:00'), $failed->getTasks()[1]->getDoneBefore());
    }

    public function testNothingWasCollectedWhenThePickupFailed(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_FAILED, Task::STATUS_TODO, Task::STATUS_TODO]);
        $dropoffs = array_slice($failed->getTasks(), 1);

        $retry = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));
        $this->assertCount(3, $retry->getTasks());

        $this->retrier->takeOver($failed, $retry);

        $this->taskManager->expects($this->once())->method('cancelTasks')->with($dropoffs);
        $this->retrier->close($failed, $this->withId($retry, 2));
    }

    public function testDropoffsCancelledAfterAFailedPickupAreDoneAgain(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_FAILED, Task::STATUS_CANCELLED]);

        $retry = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));

        $this->assertCount(2, $retry->getTasks());

        $this->taskManager->expects($this->never())->method('cancelTasks');
        $this->retrier->close($failed, $this->withId($retry, 2));
    }

    public function testNoReferenceIsMadeUp(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_DONE, Task::STATUS_FAILED]);

        $retry = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));
        $this->retrier->takeOver($failed, $retry);

        $this->assertArrayNotHasKey('external_reference', $retry->getMetadata());
    }

    public function testTheRetryTakesOverWhatTheClientKnows(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_DONE, Task::STATUS_FAILED]);
        $failed->setExternalReference('REF-1');
        $failed->setMetadata('rdc', ['lo_uri' => 'https://bol.test/sr/1']);
        [$pickup, $dropoff] = $failed->getTasks();
        $dropoff->setMetadata('barcode', 'DBS-0042');
        $dropoff->setMetadata('unrelated', 'x');

        $import = $this->ediMessage(EDIFACTMessage::DIRECTION_INBOUND, EDIFACTMessage::MESSAGE_TYPE_SCONTR);
        $report = $this->ediMessage(EDIFACTMessage::DIRECTION_OUTBOUND, EDIFACTMessage::MESSAGE_TYPE_REPORT);
        foreach ([$pickup, $dropoff] as $task) {
            $task->addEdifactMessage($import);
            $task->addEdifactMessage($report);
        }

        $retry = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));
        $this->retrier->takeOver($failed, $retry);

        $this->assertSame('REF-1', $retry->getExternalReference());
        $this->assertSame(1, $retry->getMetadata()['retry_of']);
        $this->assertSame([
            'lo_uri' => 'https://bol.test/sr/1',
            'service_id' => '1',
            'activity_id' => '10.transport',
        ], $retry->getMetadata()['rdc']);

        // Its own reports are to come: only the import
        $this->assertSame([$import], $retry->getPickup()->getEdifactMessages()->toArray());
        $this->assertSame([$import], $retry->getDropoff()->getEdifactMessages()->toArray());

        $this->assertSame(['LABEL-10'], $retry->getPickup()->getMetadata()['contractor_barcodes']);
        $this->assertSame(['LABEL-11'], $retry->getDropoff()->getMetadata()['contractor_barcodes']);
        $this->assertSame('DBS-0042', $retry->getDropoff()->getMetadata()['barcode']);
        $this->assertArrayNotHasKey('unrelated', $retry->getDropoff()->getMetadata());
    }

    public function testDropoffsCanFailOneAfterTheOther(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_DONE, Task::STATUS_FAILED, Task::STATUS_TODO]);
        $this->taskManager->expects($this->never())->method('cancelTasks');

        $retry = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));
        $this->retrier->close($failed, $this->withId($retry, 2));
        $this->assertNotRetryable('already_retried', $failed);

        $failed->getTasks()[2]->setStatus(Task::STATUS_FAILED);

        $second = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));
        $this->assertCount(2, $second->getTasks());
        $this->assertSame($failed->getTasks()[2]->getAddress(), $second->getDropoff()->getAddress());
    }

    public function testOnlyAFailureAtASubcontractorCanBeDoneAgain(): void
    {
        $this->assertNotRetryable('not_failed', $this->delivery([Task::STATUS_DONE, Task::STATUS_FAILED]));

        $forContractor = $this->failedDelivery([Task::STATUS_DONE, Task::STATUS_FAILED]);
        $forContractor->getPickup()->setMetadata('subcontract_ref', 'a.coopcycle.org/tasks/12');
        $this->assertNotRetryable('done_for_contractor', $forContractor);
    }

    public function testTheRetryIsForTheSameStore(): void
    {
        $failed = $this->failedDelivery([Task::STATUS_DONE, Task::STATUS_FAILED]);
        $retry = $this->retrier->createDraft($failed, new \DateTimeImmutable(self::NOW));
        $retry->setStore(new Store());

        $this->expectExceptionObject(new DeliveryNotRetryableException('other_store'));
        $this->retrier->takeOver($failed, $retry);
    }

    private function assertNotRetryable(string $reason, Delivery $delivery): void
    {
        try {
            $this->retrier->assertRetryable($delivery);
            $this->fail('The delivery should not be retryable');
        } catch (DeliveryNotRetryableException $e) {
            $this->assertSame(sprintf('subcontracting.retry.error.%s', $reason), $e->getTranslationKey());
        }
    }

    /**
     * @param string[] $statuses of the pickup, then of the dropoffs
     */
    private function failedDelivery(array $statuses): Delivery
    {
        $delivery = $this->delivery($statuses);

        $subcontract = Subcontract::create(
            new Subcontractor(), $delivery, $delivery->getTasks(), 800, [], new \DateTimeImmutable('+1 hour')
        );
        $subcontract->received(63);
        $subcontract->accept(new \DateTimeImmutable());
        $subcontract->fail();

        return $delivery;
    }

    private function delivery(array $statuses): Delivery
    {
        $tasks = [];
        foreach ($statuses as $index => $status) {
            $address = new Address();
            $address->setGeo(new GeoCoordinates(48.85, 2.35 + $index / 100));

            $task = new Task();
            $task->setType(0 === $index ? Task::TYPE_PICKUP : Task::TYPE_DROPOFF);
            $task->setAddress($address);
            $task->setStatus($status);
            $task->setDoneAfter(new \DateTime('2026-12-07 10:00:00'));
            $task->setDoneBefore(new \DateTime(0 === $index ? '2026-12-07 11:00:00' : '2026-12-07 13:00:00'));
            $tasks[] = $this->withId($task, 10 + $index);
        }

        $delivery = Delivery::createWithTasks(...$tasks);
        $delivery->setStore($this->store);

        return $this->withId($delivery, 1);
    }

    private function ediMessage(string $direction, string $type): EDIFACTMessage
    {
        $message = new EDIFACTMessage();
        $message->setDirection($direction);
        $message->setMessageType($type);

        return $message;
    }

    /**
     * @template T of object
     * @param T $object
     * @return T
     */
    private function withId(object $object, int $id): object
    {
        $class = new \ReflectionClass($object);
        while (!$class->hasProperty('id')) {
            $class = $class->getParentClass();
        }
        $class->getProperty('id')->setValue($object, $id);

        return $object;
    }
}
