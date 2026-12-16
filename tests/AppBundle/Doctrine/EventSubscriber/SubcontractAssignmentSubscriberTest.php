<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\User;
use AppBundle\Enum\SubcontractState;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Tasks are assigned from many places, so the guard lives in a Doctrine
 * listener: it runs against a real flush, rolled back after each test.
 */
class SubcontractAssignmentSubscriberTest extends KernelTestCase
{
    use ProphecyTrait;

    private ?EntityManagerInterface $entityManager;
    private ObjectProphecy $client;
    private User $courier;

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

        // NO CALL TO A REAL SUBCONTRACTOR
        $this->client = $this->prophesize(SubcontractorClient::class);
        $container->set(SubcontractorClient::class, $this->client->reveal());

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        // LOAD AND PERSIST FIXTURES
        $container->get(UserManipulator::class)->create('subcontract_courier', 'not-a-password', 'subcontract_courier@example.org', true, false);
        $this->courier = $container->get(UserManagerInterface::class)->findUserByUsername('subcontract_courier');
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

    public function testAssigningAPendingSubcontractWithdrawsItFirst(): void
    {
        $subcontract = $this->createSubcontract(received: true);

        $this->client->withdraw(Argument::that(fn(Subcontract $s) => $s->getId() === $subcontract->getId()))
            ->shouldBeCalledOnce()
            ->willReturn(['id' => 42, 'state' => 'withdrawn']);

        $pickup = $subcontract->getDelivery()->getPickup();
        $pickup->assignTo($this->courier);
        $this->entityManager->flush();

        $this->entityManager->clear();
        $subcontract = $this->entityManager->find(Subcontract::class, $subcontract->getId());

        $this->assertSame(SubcontractState::WITHDRAWN, $subcontract->getState());
        $this->assertNull($subcontract->getDelivery()->getPickup()->getSubcontract());
        $this->assertNull($subcontract->getDelivery()->getDropoff()->getSubcontract());
        $this->assertSame('subcontract_courier', $subcontract->getDelivery()->getPickup()->getAssignedCourier()->getUsername());
    }

    public function testAssigningAnAcceptedSubcontractIsRefused(): void
    {
        $subcontract = $this->createSubcontract(received: true);
        $subcontract->accept(new \DateTimeImmutable());
        $this->entityManager->flush();

        $this->client->withdraw(Argument::any())->shouldNotBeCalled();

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('This delivery is done by Coop B, it can\'t be assigned');

        $subcontract->getDelivery()->getDropoff()->assignTo($this->courier);
        $this->entityManager->flush();
    }

    public function testAssigningASubcontractTheSubcontractorJustAcceptedIsRefused(): void
    {
        $subcontract = $this->createSubcontract(received: true);

        $this->client->withdraw(Argument::any())->willThrow(new RequestAlreadyAcceptedException('Coop B has already accepted'));

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('Coop B has just accepted this delivery, it can\'t be assigned');

        $subcontract->getDelivery()->getDropoff()->assignTo($this->courier);
        $this->entityManager->flush();
    }

    public function testAssigningASubcontractBeingSentIsRefused(): void
    {
        $subcontract = $this->createSubcontract(received: false);

        $this->client->withdraw(Argument::any())->shouldNotBeCalled();

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('This delivery is being sent to Coop B, try again in a moment');

        $subcontract->getDelivery()->getDropoff()->assignTo($this->courier);
        $this->entityManager->flush();
    }

    private function createSubcontract(bool $received): Subcontract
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

        if ($received) {
            $subcontract->received(42);
        }

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($subcontractor);
        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        return $subcontract;
    }
}
