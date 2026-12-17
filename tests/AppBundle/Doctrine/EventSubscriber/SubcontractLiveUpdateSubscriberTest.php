<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Message\Subcontracting\SubcontractUpdated;
use AppBundle\Service\LiveUpdates;
use AppBundle\Service\RoutingInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Subcontracts change in many places, so the dispatch boards are told on
 * flush. Runs against a real flush, rolled back after each test.
 */
class SubcontractLiveUpdateSubscriberTest extends KernelTestCase
{
    private ?EntityManagerInterface $entityManager;

    /** @var array<int,array{0:mixed,1:array}> */
    private array $published = [];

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

        // WHAT REACHES THE DISPATCHERS
        $liveUpdates = $this->createMock(LiveUpdates::class);
        $liveUpdates->method('toDispatchers')->willReturnCallback(function ($message, array $data = []): void {
            $this->published[] = [$message, $data];
        });
        $container->set(LiveUpdates::class, $liveUpdates);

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

    public function testTheBoardsSeeANewSubcontract(): void
    {
        $this->createSubcontract();

        $tasks = $this->publishedTasks();

        $this->assertCount(2, $tasks);
        $this->assertSame([
            'state' => 'pending',
            'subcontractor' => 'Coop B',
            'expiresAt' => (new \DateTimeImmutable('2026-12-07 09:30:00'))->format(\DateTimeInterface::ATOM),
        ], $tasks[0]['subcontract']);
    }

    public function testTheBoardsSeeTheAcceptance(): void
    {
        $subcontract = $this->createSubcontract();
        $this->published = [];

        $subcontract->accept(new \DateTimeImmutable());
        $this->entityManager->flush();

        $tasks = $this->publishedTasks();

        $this->assertCount(2, $tasks);
        $this->assertSame('accepted', $tasks[1]['subcontract']['state']);
    }

    public function testTheBoardsSeeTheTasksComeBack(): void
    {
        $subcontract = $this->createSubcontract();
        $this->published = [];

        $subcontract->reject('No courier left', new \DateTimeImmutable());
        $this->entityManager->flush();

        $tasks = $this->publishedTasks();

        $this->assertCount(2, $tasks);
        $this->assertNull($tasks[0]['subcontract']);

        // The board says why
        $this->assertSame([
            'state' => 'rejected',
            'subcontractor' => 'Coop B',
            'delivery' => sprintf('#%d', $subcontract->getDelivery()->getId()),
            'reason' => 'No courier left',
        ], $this->publishedSubcontract());
    }

    public function testNothingIsSentWhenTheStateStays(): void
    {
        $subcontract = $this->createSubcontract();
        $this->published = [];

        $subcontract->received(42);
        $this->entityManager->flush();

        $this->assertSame([], $this->publishedTasks());
    }

    private function publishedTasks(): array
    {
        return $this->publishedUpdate()['tasks'] ?? [];
    }

    private function publishedSubcontract(): ?array
    {
        return $this->publishedUpdate()['subcontract'] ?? null;
    }

    private function publishedUpdate(): array
    {
        $updates = array_values(array_filter($this->published, fn (array $published): bool => $published[0] instanceof SubcontractUpdated));

        return $updates[0][1] ?? [];
    }

    private function createSubcontract(): Subcontract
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

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($subcontractor);
        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        return $subcontract;
    }
}
