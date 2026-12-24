<?php

declare(strict_types=1);

namespace Tests\AppBundle\MessageHandler\Subcontracting;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Domain\Task\Event\TaskCancelled;
use AppBundle\Domain\Task\Event\TaskSubcontractReturned;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractorRule;
use AppBundle\Entity\Sylius\ArbitraryPrice;
use AppBundle\Entity\Sylius\UseArbitraryPrice;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use AppBundle\Fixtures\DatabasePurger;
use AppBundle\Message\DeliveryCreated;
use AppBundle\Message\Subcontracting\CheckDeliveryTaken;
use AppBundle\Message\Subcontracting\SendSubcontract;
use AppBundle\MessageHandler\Subcontracting\SendNewDeliveriesToSubcontractors;
use AppBundle\MessageHandler\Subcontracting\WatchUntakenDeliveries;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\LiveUpdates;
use AppBundle\Service\RoutingInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * A new store delivery goes to the subcontractor through the container's
 * handler, sender and Doctrine. The messages the
 * sender queues are kept instead of going through Redis.
 */
class SendNewDeliveriesToSubcontractorsFlowTest extends KernelTestCase
{
    private ?EntityManagerInterface $entityManager;

    /** @var object[] */
    private array $queued = [];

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

        $container->set(LiveUpdates::class, $this->createMock(LiveUpdates::class));

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->queued[] = $message;

            return new Envelope($message);
        });
        $container->set('messenger.default_bus', $bus);

        $this->entityManager = $container->get(EntityManagerInterface::class);

        // Pricing a delivery needs the delivery product, taxes and payment methods
        $purger = $container->get(DatabasePurger::class);
        $purger->purge();
        $purger->resetSequences();
        $container->get('fidry_alice_data_fixtures.loader.doctrine')->load([
            __DIR__.'/../../../../fixtures/ORM/settings_mandatory.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_channels.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_products.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_taxation.yml',
            __DIR__.'/../../../../fixtures/ORM/payment_methods.yml',
        ], $_SERVER);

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

    public function testADeliveryOfTheRuleStoreIsSent(): void
    {
        $store = $this->createStore('Shop');
        $subcontractor = $this->createSubcontractor($store);
        $delivery = $this->createDelivery($store, 1200);

        $this->handle($delivery);

        $subcontract = $this->entityManager->getRepository(Subcontract::class)->findOneBy(['delivery' => $delivery]);

        $this->assertNotNull($subcontract);
        $this->assertSame($subcontractor, $subcontract->getSubcontractor());
        $this->assertSame(SubcontractState::PENDING, $subcontract->getState());
        $this->assertContainsEquals(new SendSubcontract($subcontract->getId()), $this->queued);
    }

    public function testADeliveryOfAnotherStoreStaysWithUs(): void
    {
        $this->createSubcontractor($this->createStore('Shop'));
        $delivery = $this->createDelivery($this->createStore('Other shop'), 1200);

        $this->handle($delivery);

        $this->assertNull($this->entityManager->getRepository(Subcontract::class)->findOneBy(['delivery' => $delivery]));
        $this->assertEmpty($this->queued);
    }

    public function testOnACentralNodeADeliveryNobodyDoesHasAnIncidentUntilItIsSent(): void
    {
        $store = $this->createStore('Shop');
        $subcontractor = $this->createSubcontractor($store);
        $delivery = $this->createDelivery($store, 1200);
        $watcher = $this->createWatcher();

        $watcher->onCheck(new CheckDeliveryTaken($delivery->getId(), 'subcontracting.untaken.no_rule'));
        // Asked again, by a retried message for instance
        $watcher->onCheck(new CheckDeliveryTaken($delivery->getId(), 'subcontracting.untaken.no_rule'));

        [$incident] = $incidents = $this->findIncidents($delivery);
        $this->assertCount(1, $incidents);
        $this->assertSame(Incident::SUBCONTRACTOR_NEEDED, $incident->getFailureReasonCode());
        $this->assertSame('subcontracting.untaken.no_rule', $incident->getDescription());
        $this->assertSame(Incident::STATUS_OPEN, $incident->getStatus());

        $this->handle($delivery);
        $subcontract = $this->entityManager->getRepository(Subcontract::class)->findOneBy(['delivery' => $delivery]);
        $watcher->onSent(new SendSubcontract($subcontract->getId()));

        $this->assertSame(Incident::STATUS_CLOSED, $incident->getStatus());

        // Waiting for the answer: nothing to signal
        $watcher->onCheck(new CheckDeliveryTaken($delivery->getId(), 'subcontracting.untaken.no_rule'));
        $this->assertCount(1, $this->findIncidents($delivery));

        // Refused: signalled again, once for the delivery
        $subcontract->reject('No courier', new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->queued = [];
        foreach ($delivery->getTasks() as $task) {
            $watcher->onReturned(new TaskSubcontractReturned($task, $subcontractor->getName(), 'rejected', 'No courier'));
        }

        $this->assertEquals([new CheckDeliveryTaken($delivery->getId(), 'subcontracting.untaken.rejected', [
            '%subcontractor%' => 'Coop B',
            '%reason%' => 'No courier',
        ])], $this->queued);

        $watcher->onCheck($this->queued[0]);
        $this->assertCount(2, $this->findIncidents($delivery));
    }

    public function testOnACentralNodeCancellingClosesTheIncident(): void
    {
        $delivery = $this->createDelivery($this->createStore('Shop'), 1200);
        $watcher = $this->createWatcher();
        $watcher->onCheck(new CheckDeliveryTaken($delivery->getId(), 'subcontracting.untaken.no_rule'));

        foreach ($delivery->getTasks() as $task) {
            $task->setStatus(Task::STATUS_CANCELLED);
        }
        $this->entityManager->flush();
        $this->queued = [];
        $watcher->onAssignedOrCancelled(new TaskCancelled($delivery->getPickup()));
        $watcher->onCheck($this->queued[0]);

        $this->assertSame(Incident::STATUS_CLOSED, $this->findIncidents($delivery)[0]->getStatus());
    }

    public function testTheOtherInstancesOpenNoIncident(): void
    {
        $delivery = $this->createDelivery($this->createStore('Shop'), 1200);
        $watcher = self::getContainer()->get(WatchUntakenDeliveries::class);

        $watcher->onReturned(new TaskSubcontractReturned($delivery->getPickup(), 'Coop B', 'rejected', 'No courier'));
        $watcher->onCheck(new CheckDeliveryTaken($delivery->getId(), 'subcontracting.untaken.no_rule'));

        $this->assertEmpty($this->queued);
        $this->assertEmpty($this->findIncidents($delivery));
    }

    private function createWatcher(): WatchUntakenDeliveries
    {
        $container = self::getContainer();

        return new WatchUntakenDeliveries(
            $this->entityManager,
            $container->get(CreateIncident::class),
            $container->get('messenger.default_bus'),
            new IdentityTranslator(),
            true,
        );
    }

    /**
     * @return Incident[]
     */
    private function findIncidents(Delivery $delivery): array
    {
        return $this->entityManager->getRepository(Incident::class)->findBy(['task' => $delivery->getPickup()], ['id' => 'ASC']);
    }

    private function handle(Delivery $delivery): void
    {
        $handler = self::getContainer()->get(SendNewDeliveriesToSubcontractors::class);
        $handler->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    private function createStore(string $name): Store
    {
        $store = new Store();
        $store->setName($name);
        $store->setAddress($this->createAddress());

        $this->entityManager->persist($store);

        return $store;
    }

    private function createSubcontractor(Store $store): Subcontractor
    {
        $subcontractor = (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.org')
            ->setClientId('client')
            ->setClientSecret('s3cr3t')
            ->setSharePercent(80)
            ->setEnabled(true);

        $rule = (new SubcontractorRule())->setStores([$store]);
        $rule->setSubcontractor($subcontractor);
        $subcontractor->addRule($rule);

        $this->entityManager->persist($subcontractor);
        $this->entityManager->flush();

        return $subcontractor;
    }

    private function createDelivery(Store $store, int $price): Delivery
    {
        $delivery = Delivery::create();
        foreach ($delivery->getTasks() as $task) {
            $task->setAddress($this->createAddress());
            $task->setAfter(new \DateTime('+1 day 10:00'));
            $task->setBefore(new \DateTime('+1 day 11:00'));
        }
        $store->addDelivery($delivery);

        $this->entityManager->persist($delivery);
        self::getContainer()->get(DeliveryOrderManager::class)->createOrder($delivery, [
            'pricingStrategy' => new UseArbitraryPrice(new ArbitraryPrice(null, $price)),
        ]);
        $this->entityManager->flush();

        // Only the sender's messages count
        $this->queued = [];

        return $delivery;
    }

    private function createAddress(): Address
    {
        $address = new Address();
        $address->setStreetAddress('48, Rue de Rivoli, 75004 Paris, France');
        $address->setPostalCode('75004');
        $address->setGeo(new GeoCoordinates(48.855, 2.352));

        return $address;
    }
}
