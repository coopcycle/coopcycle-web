<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use AppBundle\MessageHandler\Subcontracting\ApplySubcontractEventHandler;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use AppBundle\Service\Subcontracting\SubcontractReconciler;
use AppBundle\Enum\SubcontractState;
use Doctrine\ORM\EntityManagerInterface;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Runs against the database, rolled back after each test: which subcontracts
 * are idle is a query, and the missed events are applied for real.
 */
class SubcontractReconcilerTest extends KernelTestCase
{
    use ProphecyTrait;

    private const NOW = '2026-12-07 12:00:00';

    private ?EntityManagerInterface $entityManager;
    private ObjectProphecy $client;

    /** @var string[] ids of the events sent to be applied */
    private array $dispatched = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $container = self::getContainer();

        // Persisting a delivery computes its distance through the routing engine
        $routing = $this->createMock(RoutingInterface::class);
        $routing->method('getDistance')->willReturn(0);
        $routing->method('getDuration')->willReturn(0);
        $routing->method('getPolyline')->willReturn('');
        $container->set('routing_service', $routing);

        $this->client = $this->prophesize(SubcontractorClient::class);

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

    // ----------------------------------------------------------------------
    // WHICH SUBCONTRACTS
    // ----------------------------------------------------------------------

    public function testOnlyAsksAboutSubcontractsWaitingWithoutNews(): void
    {
        $idle = $this->createSubcontract(accepted: true);
        $busy = $this->createSubcontract(accepted: true, idle: false);
        $withRecentEvent = $this->createSubcontract(accepted: true);
        $notReceived = $this->createSubcontract(received: false);
        $expired = $this->createSubcontract(expiresAt: '2026-12-07 11:55:00');
        $pending = $this->createSubcontract(expiresAt: '2026-12-07 12:30:00');
        $final = $this->createSubcontract(accepted: true);
        $final->release('No courier left');
        $this->entityManager->flush();
        $this->makeIdle($final);

        $event = new SubcontractEvent('1b4e28ba-2fa1-41d2-883f-0016d3cca427', $withRecentEvent, SubcontractEvent::TASK_STARTED, new \DateTime(self::NOW), []);
        $this->entityManager->persist($event);
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE subcontract_event SET created_at = :at WHERE id = :id',
            ['at' => '2026-12-07 11:50:00', 'id' => $event->getId()]
        );

        $found = $this->createReconciler()->findIdle(new \DateTimeImmutable(self::NOW), 30);

        // The test database may hold subcontracts of other tests
        $ids = array_map(fn(Subcontract $subcontract) => $subcontract->getId(), $found);

        $this->assertContains($idle->getId(), $ids);
        $this->assertContains($pending->getId(), $ids);
        foreach ([$busy, $withRecentEvent, $notReceived, $expired, $final] as $other) {
            $this->assertNotContains($other->getId(), $ids);
        }
    }

    // ----------------------------------------------------------------------
    // WHAT WE MISSED
    // ----------------------------------------------------------------------

    public function testCatchesUpOnTheAcceptanceAndTheTasks(): void
    {
        $subcontract = $this->createSubcontract(expiresAt: '2026-12-07 12:30:00');
        $this->answers($subcontract, 'accepted', ['DONE', 'DOING']);

        $missed = $this->createReconciler()->reconcile($subcontract, new \DateTimeImmutable(self::NOW));

        $this->assertSame(3, $missed);
        $this->assertSame(
            [SubcontractEvent::REQUEST_ACCEPTED, SubcontractEvent::TASK_DONE, SubcontractEvent::TASK_STARTED],
            $this->dispatchedTypes()
        );

        $this->applyDispatched();

        $subcontract = $this->reload($subcontract);
        $this->assertSame(SubcontractState::ACCEPTED, $subcontract->getState());
        $this->assertSame(Task::STATUS_DONE, $subcontract->getDelivery()->getPickup()->getStatus());
        $this->assertSame(Task::STATUS_DOING, $subcontract->getDelivery()->getDropoff()->getStatus());
    }

    public function testWhatWeMissedKeepsItsTimeAndWhoSigned(): void
    {
        $subcontract = $this->createSubcontract(accepted: true);
        $this->answers($subcontract, 'accepted', ['DONE', 'TODO'], extra: [
            'at' => '2026-12-07T10:20:00+01:00',
            'notes' => 'Left with the concierge',
            'contactName' => 'Jane Doe',
        ]);

        $this->createReconciler()->reconcile($subcontract, new \DateTimeImmutable(self::NOW));
        $this->applyDispatched();
        $this->entityManager->flush();

        $pickup = $this->reload($subcontract)->getDelivery()->getPickup();
        $this->assertSame('Jane Doe', $pickup->getAddress()->getContactName());
        $this->assertEquals(new \DateTime('2026-12-07T10:20:00+01:00'), $pickup->getCompletedAt());
    }

    public function testAskingTwiceAddsNothing(): void
    {
        $subcontract = $this->createSubcontract(accepted: true);
        $this->answers($subcontract, 'accepted', ['DOING', 'TODO']);

        $reconciler = $this->createReconciler();
        $reconciler->reconcile($subcontract, new \DateTimeImmutable(self::NOW));

        $this->assertSame(0, $reconciler->reconcile($subcontract, new \DateTimeImmutable('2026-12-07 12:15:00')));
        $this->assertCount(1, $this->dispatched);
    }

    public function testOnlyTheTasksThatMovedOnAreCaughtUp(): void
    {
        $subcontract = $this->createSubcontract(accepted: true);
        $subcontract->getDelivery()->getPickup()->setStatus(Task::STATUS_DONE);
        $this->entityManager->flush();

        $this->answers($subcontract, 'accepted', ['DONE', 'TODO']);

        $this->assertSame(0, $this->createReconciler()->reconcile($subcontract, new \DateTimeImmutable(self::NOW)));
    }

    public function testCatchesUpOnAReleaseWithItsReason(): void
    {
        $subcontract = $this->createSubcontract(accepted: true);
        $this->answers($subcontract, 'released', ['CANCELLED', 'CANCELLED'], 'No courier left');

        $this->createReconciler()->reconcile($subcontract, new \DateTimeImmutable(self::NOW));
        $this->applyDispatched();

        $subcontract = $this->reload($subcontract);
        $this->assertSame(SubcontractState::RELEASED, $subcontract->getState());
        $this->assertSame('No courier left', $subcontract->getRejectionReason());
        $this->assertNull($subcontract->getDelivery()->getPickup()->getSubcontract());
    }

    public function testLeavesAnExpiredRequestToOurExpiry(): void
    {
        $subcontract = $this->createSubcontract(expiresAt: '2026-12-07 12:30:00');
        $this->answers($subcontract, 'expired', []);

        $this->assertSame(0, $this->createReconciler()->reconcile($subcontract, new \DateTimeImmutable(self::NOW)));
    }

    // ----------------------------------------------------------------------

    private function createReconciler(): SubcontractReconciler
    {
        $bus = $this->prophesize(MessageBusInterface::class);
        // Callbacks are bound to the prophecy, not to the test
        $dispatched = &$this->dispatched;
        $bus->dispatch(Argument::type(ApplySubcontractEvent::class))->will(function ($args) use (&$dispatched) {
            $dispatched[] = $args[0]->getEventId();

            return new Envelope($args[0]);
        });

        return new SubcontractReconciler(
            $this->entityManager,
            $this->client->reveal(),
            self::getContainer()->get(RequestPayloadBuilder::class),
            $bus->reveal(),
            new NullLogger(),
        );
    }

    /**
     * @param string[] $statuses of the pickup, then the dropoff
     * @param array<string,mixed> $extra what the answer says of the tasks that are done
     */
    private function answers(Subcontract $subcontract, string $state, array $statuses, ?string $reason = null, array $extra = []): void
    {
        $builder = self::getContainer()->get(RequestPayloadBuilder::class);
        $tasks = [$subcontract->getDelivery()->getPickup(), $subcontract->getDelivery()->getDropoff()];

        $this->client->get($subcontract)->willReturn([
            'id' => 42,
            'remoteId' => $subcontract->getId(),
            'state' => $state,
            'rejectionReason' => $reason,
            'tasks' => array_map(
                fn(Task $task, string $status) => ['ref' => $builder->getRef($task), 'status' => $status] + ('DONE' === $status ? $extra : []),
                array_slice($tasks, 0, count($statuses)),
                $statuses,
            ),
        ]);
    }

    /**
     * @return string[]
     */
    private function dispatchedTypes(): array
    {
        return array_map(
            fn(string $id) => $this->entityManager->find(SubcontractEvent::class, $id)->getType(),
            $this->dispatched
        );
    }

    private function applyDispatched(): void
    {
        $handler = self::getContainer()->get(ApplySubcontractEventHandler::class);
        foreach ($this->dispatched as $id) {
            $handler(new ApplySubcontractEvent($id));
        }
    }

    private function reload(Subcontract $subcontract): Subcontract
    {
        $this->entityManager->clear();

        return $this->entityManager->find(Subcontract::class, $subcontract->getId());
    }

    private function makeIdle(Subcontract $subcontract): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE subcontract SET updated_at = :at WHERE id = :id',
            ['at' => '2026-12-07 10:00:00', 'id' => $subcontract->getId()]
        );
    }

    private function createSubcontract(
        bool $received = true,
        bool $accepted = false,
        bool $idle = true,
        string $expiresAt = '2026-12-07 09:30:00',
    ): Subcontract {
        $delivery = Delivery::create();
        foreach ($delivery->getTasks() as $task) {
            $address = new Address();
            $address->setStreetAddress('48, Rue de Rivoli, 75004 Paris, France');
            $address->setGeo(new GeoCoordinates(48.855, 2.352));
            $task->setAddress($address);
            $task->setAfter(new \DateTime('2026-12-07 10:00:00'));
            $task->setBefore(new \DateTime('2026-12-07 13:00:00'));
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
            new \DateTimeImmutable($expiresAt),
        );

        if ($received) {
            $subcontract->received(42);
        }
        if ($accepted) {
            $subcontract->accept(new \DateTimeImmutable('2026-12-07 09:10:00'));
        }

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($subcontractor);
        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        if ($idle) {
            $this->makeIdle($subcontract);
        }

        return $subcontract;
    }
}
