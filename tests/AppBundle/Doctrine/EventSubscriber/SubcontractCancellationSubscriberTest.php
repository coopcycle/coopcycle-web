<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use ApiPlatform\Api\IriConverterInterface;
use ApiPlatform\Metadata\Put;
use AppBundle\Api\Dto\CancelTasksDto;
use AppBundle\Api\State\CancelTasksProcessor;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractRequestState;
use AppBundle\Enum\SubcontractState;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\Exception\SubcontractPickedUpException;
use AppBundle\Service\Subcontracting\RequestCanceller;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use AppBundle\Service\TaskManager;
use Doctrine\ORM\EntityManagerInterface;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Tasks are cancelled from many places, so the guard lives in a Doctrine
 * listener: it runs against a real flush, rolled back after each test.
 */
class SubcontractCancellationSubscriberTest extends KernelTestCase
{
    use ProphecyTrait;

    private ?EntityManagerInterface $entityManager;
    private ObjectProphecy $client;
    private ObjectProphecy $notifier;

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

        // NO CALL TO A REAL SUBCONTRACTOR
        $this->client = $this->prophesize(SubcontractorClient::class);
        $container->set(SubcontractorClient::class, $this->client->reveal());

        $this->notifier = $this->prophesize(ContractorNotifier::class);
        $container->set(ContractorNotifier::class, $this->notifier->reveal());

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

    public function testCancellingAPendingSubcontractWithdrawsIt(): void
    {
        $subcontract = $this->createSubcontract(received: true);

        $this->client->withdraw(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'withdrawn']);
        $this->client->cancel(Argument::any())->shouldNotBeCalled();

        $this->cancel(...$subcontract->getTasks());

        $subcontract = $this->reload($subcontract);
        $this->assertSame(SubcontractState::WITHDRAWN, $subcontract->getState());
        $this->assertSame(Task::STATUS_CANCELLED, $subcontract->getDelivery()->getPickup()->getStatus());
        $this->assertNull($subcontract->getDelivery()->getPickup()->getSubcontract());
    }

    public function testCancellingAnAcceptedSubcontractCancelsItAtTheSubcontractors(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);

        $this->client->cancel(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'cancelled']);

        $this->cancel(...$subcontract->getTasks());

        $subcontract = $this->reload($subcontract);
        $this->assertSame(SubcontractState::CANCELLED, $subcontract->getState());
        $this->assertSame(Task::STATUS_CANCELLED, $subcontract->getDelivery()->getDropoff()->getStatus());
        $this->assertSame($subcontract, $subcontract->getDelivery()->getDropoff()->getSubcontract());
    }

    public function testCancellingOneTaskCancelsTheWholeDelivery(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);

        $this->client->cancel(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'cancelled']);

        // The subcontractor stops all of it: so do we, as when cancelling the delivery
        $this->cancel($subcontract->getDelivery()->getPickup());

        $subcontract = $this->reload($subcontract);
        $this->assertSame(SubcontractState::CANCELLED, $subcontract->getState());
        foreach ($subcontract->getTasks() as $task) {
            $this->assertSame(Task::STATUS_CANCELLED, $task->getStatus());
            $this->assertSame($subcontract, $task->getSubcontract());
        }
    }

    public function testTheBulkCancelOfOneTaskCancelsTheWholeDelivery(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);

        $this->client->cancel(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'cancelled']);

        $dto = new CancelTasksDto();
        $dto->tasks = [self::getContainer()->get(IriConverterInterface::class)->getIriFromResource($subcontract->getDelivery()->getPickup())];

        $response = self::getContainer()->get(CancelTasksProcessor::class)->process($dto, new Put());
        $body = json_decode($response->getContent(), true);

        $this->assertCount(2, $body['success'], 'Both tasks come back to the board, cancelled');
        $this->assertEmpty($body['failed']);
        foreach ($this->reload($subcontract)->getTasks() as $task) {
            $this->assertSame(Task::STATUS_CANCELLED, $task->getStatus());
        }
    }

    public function testASubcontractAcceptedInTheMeantimeIsCancelled(): void
    {
        $subcontract = $this->createSubcontract(received: true);

        $this->client->withdraw(Argument::any())->willThrow(new RequestAlreadyAcceptedException('Coop B has already accepted'));
        $this->client->cancel(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'cancelled']);

        $this->cancel(...$subcontract->getTasks());

        $this->assertSame(SubcontractState::CANCELLED, $this->reload($subcontract)->getState());
    }

    public function testCancellingIsRefusedOnceTheSubcontractorPickedUp(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);

        $this->client->cancel(Argument::any())->willThrow(new SubcontractPickedUpException('Coop B picked it up'));

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('Coop B a déjà récupéré cette livraison');

        $this->cancel(...$subcontract->getTasks());
    }

    public function testCancellingIsRefusedWhenWeKnowThePickupIsDone(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);
        $subcontract->getDelivery()->getPickup()->setStatus(Task::STATUS_DONE);
        $this->entityManager->flush();

        $this->client->cancel(Argument::any())->shouldNotBeCalled();

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('Coop B a déjà récupéré cette livraison');

        $this->cancel($subcontract->getDelivery()->getDropoff());
    }

    public function testCancellingASubcontractBeingSentIsRefused(): void
    {
        $subcontract = $this->createSubcontract(received: false);

        $this->client->withdraw(Argument::any())->shouldNotBeCalled();

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('en cours d\'envoi à Coop B');

        $this->cancel(...$subcontract->getTasks());
    }

    public function testTheBulkCancelReportsARefusalAndCancelsTheOtherDeliveries(): void
    {
        $subcontracted = $this->createSubcontract(received: true, accepted: true);
        $other = $this->createSubcontract(received: true, accepted: true);

        $this->client->cancel(Argument::that(fn(Subcontract $s) => $s->getId() === $subcontracted->getId()))
            ->willThrow(new SubcontractPickedUpException('Coop B picked it up'));
        $this->client->cancel(Argument::that(fn(Subcontract $s) => $s->getId() === $other->getId()))
            ->willReturn(['state' => 'cancelled']);

        $iriConverter = self::getContainer()->get(IriConverterInterface::class);
        $dto = new CancelTasksDto();
        $dto->tasks = array_map(
            fn(Task $task) => $iriConverter->getIriFromResource($task),
            [...$subcontracted->getTasks(), ...$other->getTasks()]
        );

        $response = self::getContainer()->get(CancelTasksProcessor::class)->process($dto, new Put());
        $body = json_decode($response->getContent(), true);

        $this->assertCount(2, $body['success']);
        $this->assertCount(2, $body['failed']);
        foreach ($body['failed'] as $error) {
            $this->assertStringContainsString('Coop B a déjà récupéré cette livraison', $error);
        }

        $this->assertSame(SubcontractState::ACCEPTED, $this->reload($subcontracted)->getState());
        $this->assertSame(Task::STATUS_TODO, $this->reload($subcontracted)->getDelivery()->getPickup()->getStatus());
        $this->assertSame(SubcontractState::CANCELLED, $this->reload($other)->getState());
    }

    // ----------------------------------------------------------------------
    // IN A CHAIN: WE DO IT FOR A CONTRACTOR, AND HANDED IT ON
    // ----------------------------------------------------------------------

    public function testTheContractorsCancelStopsOurSubcontractorFirst(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);
        $request = $this->createRequest($subcontract->getDelivery());

        $this->client->cancel(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'cancelled']);
        $this->notifier->requestCancelled($request)->shouldBeCalledOnce();

        self::getContainer()->get(RequestCanceller::class)->cancel($request);

        $this->assertSame(SubcontractState::CANCELLED, $this->reload($subcontract)->getState());
        $this->assertSame(SubcontractRequestState::CANCELLED, $this->entityManager->find(SubcontractRequest::class, $request->getId())->getState());
    }

    public function testTheContractorsCancelIsRefusedOnceOurSubcontractorPickedUp(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);
        $request = $this->createRequest($subcontract->getDelivery());

        $this->client->cancel(Argument::any())->willThrow(new SubcontractPickedUpException('Coop B picked it up'));
        $this->notifier->requestCancelled(Argument::any())->shouldNotBeCalled();

        try {
            self::getContainer()->get(RequestCanceller::class)->cancel($request);
            $this->fail('The cancel went through');
        } catch (ConflictHttpException $e) {
            $this->assertStringContainsString('Coop B a déjà récupéré cette livraison', $e->getMessage());
        }

        $this->assertSame(SubcontractState::ACCEPTED, $this->reload($subcontract)->getState());
        $this->assertSame(SubcontractRequestState::ACCEPTED, $this->entityManager->find(SubcontractRequest::class, $request->getId())->getState());
    }

    public function testGivingItBackStopsOurSubcontractorFirst(): void
    {
        $subcontract = $this->createSubcontract(received: true, accepted: true);
        $request = $this->createRequest($subcontract->getDelivery());

        $this->client->cancel(Argument::type(Subcontract::class))->shouldBeCalledOnce()->willReturn(['state' => 'cancelled']);
        $this->notifier->requestReleased($request)->shouldBeCalledOnce();

        self::getContainer()->get(RequestCanceller::class)->release($request, 'No courier left');

        $this->assertSame(SubcontractState::CANCELLED, $this->reload($subcontract)->getState());
        $this->assertSame(SubcontractRequestState::RELEASED, $this->entityManager->find(SubcontractRequest::class, $request->getId())->getState());
    }

    private function cancel(Task ...$tasks): void
    {
        self::getContainer()->get(TaskManager::class)->cancelTasks($tasks);
        $this->entityManager->flush();
    }

    private function reload(Subcontract $subcontract): Subcontract
    {
        $this->entityManager->clear();

        return $this->entityManager->find(Subcontract::class, $subcontract->getId());
    }

    private function createRequest(Delivery $delivery): SubcontractRequest
    {
        $store = new Store();
        $store->setName('Coop Z');

        $contractor = (new Contractor())
            ->setBaseUrl('https://z.coopcycle.org')
            ->setEventSecret('s3cr3t')
            ->setStore($store);

        $request = SubcontractRequest::create($contractor, 'remote-1', [], 1250, ['z.coopcycle.org'], new \DateTimeImmutable('+30 minutes'));
        $request->accept($delivery);

        $this->entityManager->persist($store);
        $this->entityManager->persist($contractor);
        $this->entityManager->persist($request);
        $this->entityManager->flush();

        return $request;
    }

    private function createSubcontract(bool $received, bool $accepted = false): Subcontract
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
        if ($accepted) {
            $subcontract->accept(new \DateTimeImmutable());
        }

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($subcontractor);
        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        return $subcontract;
    }
}
