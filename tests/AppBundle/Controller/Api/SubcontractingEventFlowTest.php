<?php

declare(strict_types=1);

namespace Tests\AppBundle\Controller\Api;

use AppBundle\Controller\Api\SubcontractingEventController;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskEvent;
use AppBundle\Enum\SubcontractState;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\EventSignature;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * An event goes from the endpoint to our tasks through the real Doctrine and
 * TaskManager, rolled back after each test. The message the endpoint queues
 * goes through the bus as when a worker receives it, without Redis.
 */
class SubcontractingEventFlowTest extends KernelTestCase
{
    private ?EntityManagerInterface $entityManager;

    /** @var ApplySubcontractEvent[] */
    private array $queued = [];

    protected function setUp(): void
    {
        // SET UP SYMFONY
        parent::setUp();
        self::bootKernel();

        $container = self::getContainer();

        // Persisting a delivery computes its distance through the routing engine
        $routing = $this->createMock(RoutingInterface::class);
        $routing->method('getDistance')->willReturn(0);
        $routing->method('getDuration')->willReturn(0);
        $routing->method('getPolyline')->willReturn('');
        $container->set('routing_service', $routing);

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        $this->entityManager->close();
        $this->entityManager = null;

        parent::tearDown();
    }

    public function testTheSubcontractorCompletesTheDelivery(): void
    {
        $subcontract = $this->createAcceptedSubcontract();
        $delivery = $subcontract->getDelivery();

        $this->receive($subcontract, 'task.started', $delivery->getPickup());
        $this->receive($subcontract, 'task.done', $delivery->getPickup(), ['notes' => 'Picked up']);
        $this->receive($subcontract, 'task.done', $delivery->getDropoff(), ['notes' => 'Left with the concierge']);

        $this->entityManager->clear();
        $subcontract = $this->entityManager->find(Subcontract::class, $subcontract->getId());

        $this->assertSame(SubcontractState::COMPLETED, $subcontract->getState());
        $this->assertSame(Task::STATUS_DONE, $subcontract->getDelivery()->getPickup()->getStatus());
        $this->assertSame(Task::STATUS_DONE, $subcontract->getDelivery()->getDropoff()->getStatus());
        $this->assertCount(3, $this->entityManager->getRepository(SubcontractEvent::class)->findBy(['subcontract' => $subcontract->getId()]));
    }

    /**
     * A worker handles the events of the tasks after the message that caused
     * them, once everything was saved.
     */
    public function testTheHistoryOfTheTasksIsKept(): void
    {
        $subcontract = $this->createAcceptedSubcontract();
        $delivery = $subcontract->getDelivery();

        $this->receive($subcontract, 'task.started', $delivery->getPickup());
        $this->receive($subcontract, 'task.done', $delivery->getPickup());
        $this->receive($subcontract, 'task.failed', $delivery->getDropoff(), ['notes' => 'Nobody home']);

        $this->entityManager->clear();
        $delivery = $this->entityManager->find(Subcontract::class, $subcontract->getId())->getDelivery();
        $history = fn(Task $task): array => array_map(fn(TaskEvent $event): string => $event->getName(), $task->getEvents()->toArray());

        $this->assertContains('task:started', $history($delivery->getPickup()));
        $this->assertContains('task:done', $history($delivery->getPickup()));
        $this->assertContains('task:incident-reported', $history($delivery->getDropoff()));
        $this->assertContains('task:failed', $history($delivery->getDropoff()));
    }

    public function testAFailureReportsItsIncidentOnce(): void
    {
        $subcontract = $this->createAcceptedSubcontract();
        $delivery = $subcontract->getDelivery();

        $this->receive($subcontract, 'task.done', $delivery->getPickup());
        $this->receive($subcontract, 'task.failed', $delivery->getDropoff(), ['notes' => 'Storm', 'failureReasonCode' => 'WEATHER']);

        $this->entityManager->clear();
        $dropoff = $this->entityManager->find(Subcontract::class, $subcontract->getId())->getDelivery()->getDropoff();
        $reported = array_values(array_filter(
            $dropoff->getEvents()->toArray(),
            fn(TaskEvent $event): bool => 'task:incident-reported' === $event->getName()
        ));

        $this->assertCount(1, $reported);
        $this->assertSame($dropoff->getIncidents()->first()->getId(), $reported[0]->getData()['incident_id']);
        $this->assertTrue($dropoff->containsEventWithName('task:failed'));
    }

    public function testTheTimeOfTheSubcontractorIsOnlyForItsEvent(): void
    {
        $subcontract = $this->createAcceptedSubcontract();
        $pickup = $subcontract->getDelivery()->getPickup();

        $this->receive($subcontract, 'task.done', $pickup);

        // The history is written after the event is applied: it still had the time
        $this->assertEquals(new \DateTime('2026-12-07T11:42:00+01:00'), $pickup->getLastEvent('task:done')->getCreatedAt());
        $this->assertNull($pickup->getHappenedAt());
    }

    public function testTheTimeOfAnEventThatComesTooEarlyIsForgotten(): void
    {
        $subcontract = $this->createAcceptedSubcontract();
        $dropoff = $subcontract->getDelivery()->getDropoff();

        try {
            $this->receive($subcontract, 'task.done', $dropoff);
            $this->fail('The pickup is not done yet');
        } catch (HandlerFailedException) {
            $this->assertNull($dropoff->getHappenedAt());
        }
    }

    public function testAnEventSentTwiceIsStoredOnce(): void
    {
        $subcontract = $this->createAcceptedSubcontract();
        $eventId = Uuid::uuid4()->toString();

        $this->receive($subcontract, 'task.done', $subcontract->getDelivery()->getPickup(), [], $eventId);
        $this->receive($subcontract, 'task.done', $subcontract->getDelivery()->getPickup(), [], $eventId);

        $this->assertCount(1, $this->queued);
        $this->assertCount(1, $this->entityManager->getRepository(SubcontractEvent::class)->findBy(['subcontract' => $subcontract->getId()]));
    }

    private function receive(Subcontract $subcontract, string $type, Task $task, array $data = [], ?string $eventId = null): void
    {
        $container = self::getContainer();

        $body = json_encode([
            'id' => $eventId ?? Uuid::uuid4()->toString(),
            'type' => $type,
            'subcontract' => $subcontract->getId(),
            'occurredAt' => '2026-12-07T11:42:00+01:00',
            'data' => array_merge(['ref' => $container->get(RequestPayloadBuilder::class)->getRef($task)], $data),
        ], JSON_UNESCAPED_SLASHES);

        $request = Request::create('/api/subcontracting/events', 'POST', content: $body);
        $request->headers->set(EventSignature::HEADER, EventSignature::sign($body, $subcontract->getSubcontractor()->getEventSecret()));

        $queued = count($this->queued);
        $response = (new SubcontractingEventController($this->entityManager, $this->createQueue(), new NullLogger()))->receiveAction($request);
        $this->assertSame(202, $response->getStatusCode());

        foreach (array_slice($this->queued, $queued) as $message) {
            $container->get(MessageBusInterface::class)->dispatch(new Envelope($message, [new ReceivedStamp('async')]));
        }
    }

    private function createQueue(): MessageBusInterface
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (ApplySubcontractEvent $message): Envelope {
            $this->queued[] = $message;

            return new Envelope($message);
        });

        return $bus;
    }

    private function createAcceptedSubcontract(): Subcontract
    {
        $delivery = Delivery::create();
        foreach ($delivery->getTasks() as $task) {
            $address = new Address();
            $address->setStreetAddress('48, Rue de Rivoli, 75004 Paris, France');
            $address->setGeo(new GeoCoordinates(48.855, 2.352));
            $task->setAddress($address);
            $task->setAfter(new \DateTime('2026-12-07 10:00:00'));
            $task->setBefore(new \DateTime('2026-12-07 11:00:00'));
        }

        $subcontractor = (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.org')
            ->setClientId('client')
            ->setClientSecret('s3cr3t')
            ->setSharePercent(80);

        $subcontract = Subcontract::create(
            $subcontractor,
            $delivery,
            array_values($delivery->getTasks()),
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07 09:30:00'),
        );
        $subcontract->received(42);
        $subcontract->accept(new \DateTimeImmutable('2026-12-07 09:10:00'));

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($subcontractor);
        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        return $subcontract;
    }
}
