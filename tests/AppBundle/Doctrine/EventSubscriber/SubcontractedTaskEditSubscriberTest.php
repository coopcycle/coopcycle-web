<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Service\RoutingInterface;
use Doctrine\ORM\EntityManagerInterface;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * A delivery we sent to a subcontractor, changed in a real flush,
 * rolled back after each test.
 */
class SubcontractedTaskEditSubscriberTest extends KernelTestCase
{
    use ProphecyTrait;

    private ?EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $container = self::getContainer();

        $routing = $this->prophesize(RoutingInterface::class);
        $routing->route(Argument::cetera())->willReturn(['routes' => [['legs' => [['duration' => 600]]]]]);
        $routing->getDistance(Argument::cetera())->willReturn(1000);
        $routing->getDuration(Argument::cetera())->willReturn(600);
        $routing->getPolyline(Argument::cetera())->willReturn('');
        $container->set('routing_service', $routing->reveal());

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

    public function testAnAddressOfASentDeliveryCantBeEdited(): void
    {
        $delivery = $this->createDelivery();
        $this->send($delivery);

        $delivery->getDropoff()->getAddress()->setStreetAddress('1, Place de la Nation, 75011 Paris, France');

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('Coop B');

        $this->entityManager->flush();
    }

    public function testAnAcceptedDeliveryCantGoToAnotherAddress(): void
    {
        $delivery = $this->createDelivery();
        $this->send($delivery)->accept(new \DateTime());
        $this->entityManager->flush();

        $delivery->getDropoff()->setAddress($this->createAddress(0.05));

        $this->expectException(ConflictHttpException::class);

        $this->entityManager->flush();
    }

    public function testTheTimeWindowOfASentDeliveryCantChange(): void
    {
        $delivery = $this->createDelivery();
        $this->send($delivery);

        $delivery->getPickup()->setBefore(new \DateTime('2026-12-04 13:00:00'));

        $this->expectException(ConflictHttpException::class);

        $this->entityManager->flush();
    }

    public function testADeliveryGivenBackCanBeChanged(): void
    {
        $delivery = $this->createDelivery();
        $this->send($delivery)->reject('Too far', new \DateTime());
        $this->entityManager->flush();

        $delivery->getDropoff()->setComments('Ring twice');
        $delivery->getDropoff()->getAddress()->setContactName('Jane');
        $this->entityManager->flush();

        $this->entityManager->refresh($delivery->getDropoff());
        $this->assertSame('Ring twice', $delivery->getDropoff()->getComments());
    }

    public function testOurOwnDeliveriesCanBeChanged(): void
    {
        $delivery = $this->createDelivery();
        $this->entityManager->persist($delivery);
        $this->entityManager->flush();

        $delivery->getDropoff()->setComments('Ring twice');
        $delivery->getDropoff()->setBefore(new \DateTime('2026-12-04 13:00:00'));
        $this->entityManager->flush();

        $this->entityManager->refresh($delivery->getDropoff());
        $this->assertSame('Ring twice', $delivery->getDropoff()->getComments());
    }

    public function testAPickupAtTheSameAddressCanBeSignedFor(): void
    {
        $sent = $this->createDelivery();
        $this->send($sent);

        // Another delivery of the same store
        $ours = $this->createDelivery();
        $ours->getPickup()->setAddress($sent->getPickup()->getAddress());
        $this->entityManager->persist($ours);
        $this->entityManager->flush();

        $ours->getPickup()->setStatus(Task::STATUS_DONE);
        $ours->getPickup()->getAddress()->setContactName('Jane');
        $this->entityManager->flush();

        $this->entityManager->refresh($ours->getPickup());
        $this->assertSame(Task::STATUS_DONE, $ours->getPickup()->getStatus());
    }

    public function testTheContactOfASentDeliveryCantBeEdited(): void
    {
        $delivery = $this->createDelivery();
        $this->send($delivery);

        $delivery->getDropoff()->getAddress()->setContactName('Jane');

        $this->expectException(ConflictHttpException::class);

        $this->entityManager->flush();
    }

    private function createDelivery(): Delivery
    {
        $delivery = Delivery::create();
        foreach ($delivery->getTasks() as $i => $task) {
            $task->setAddress($this->createAddress($i / 100));
            $task->setAfter(new \DateTime('2026-12-04 08:00:00'));
            $task->setBefore(new \DateTime('2026-12-04 12:00:00'));
        }

        return $delivery;
    }

    private function createAddress(float $offset): Address
    {
        $address = new Address();
        $address->setStreetAddress('48, Rue de Rivoli, 75004 Paris, France');
        $address->setGeo(new GeoCoordinates(48.855, 2.352 + $offset));

        return $address;
    }

    private function send(Delivery $delivery): Subcontract
    {
        $subcontractor = (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.org')
            ->setClientId('client')
            ->setClientSecret('secret')
            ->setEventSecret('s3cr3t');

        $subcontract = Subcontract::create($subcontractor, $delivery, $delivery->getTasks(), 1000, [], new \DateTime('+30 minutes'));

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($subcontractor);
        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        return $subcontract;
    }
}
