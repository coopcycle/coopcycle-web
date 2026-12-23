<?php

declare(strict_types=1);

namespace Tests\AppBundle\MessageHandler\Subcontracting;

use AppBundle\Domain\Task\Event\TaskSubcontractReturned;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Enum\SubcontractState;
use AppBundle\Message\Subcontracting\ExpireSubcontract;
use AppBundle\Message\Subcontracting\SendSubcontract;
use AppBundle\Message\Subcontracting\SubcontractReturned;
use AppBundle\MessageHandler\Subcontracting\ExpireSubcontractHandler;
use AppBundle\MessageHandler\Subcontracting\SendSubcontractHandler;
use AppBundle\Service\LiveUpdates;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use AppBundle\Service\Subcontracting\SubcontractHistory;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use AppBundle\Service\Subcontracting\SubcontractUpdater;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\HttpClient\Exception\ServerException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class SubcontractHandlersTest extends TestCase
{
    use ProphecyTrait;

    /** @var TaskSubcontractReturned[] what the task history got */
    private array $history = [];

    /** @var array what reached our dispatchers */
    private array $published = [];

    public function testAppliesTheAnswerOfASubcontractorThatAcceptsOnArrival(): void
    {
        $subcontract = $this->createSubcontract();

        $client = $this->prophesize(SubcontractorClient::class);
        $client->send($subcontract->getSubcontractor(), ['remoteId' => $subcontract->getId()])
            ->willReturn(['id' => 42, 'state' => 'accepted', 'rejectionReason' => null]);

        $this->createSendHandler($subcontract, $client->reveal())(new SendSubcontract($subcontract->getId()));

        $this->assertSame(SubcontractState::ACCEPTED, $subcontract->getState());
        $this->assertSame(42, $subcontract->getRemoteId());
        $this->assertEmpty($this->history);
    }

    public function testAppliesTheAnswerOfASubcontractorThatRejectsOnArrival(): void
    {
        $subcontract = $this->createSubcontract();

        $client = $this->prophesize(SubcontractorClient::class);
        $client->send(Argument::cetera())->willReturn(['id' => 42, 'state' => 'rejected', 'rejectionReason' => 'closed']);

        $this->createSendHandler($subcontract, $client->reveal())(new SendSubcontract($subcontract->getId()));

        $this->assertSame(SubcontractState::REJECTED, $subcontract->getState());
        $this->assertSame('closed', $subcontract->getRejectionReason());
        $this->assertNull($subcontract->getDelivery()->getPickup()->getSubcontract());
        $this->assertHistory('rejected', 'closed');
    }

    public function testTheTasksComeBackAtOnceWhenTheSubcontractorRefusesOurCall(): void
    {
        $subcontract = $this->createSubcontract();

        // Wrong or revoked connection code: it never got the request, retrying won't help
        $client = $this->prophesize(SubcontractorClient::class);
        $client->send(Argument::cetera())->willThrow(new ClientException($this->response(401)));

        $this->createSendHandler($subcontract, $client->reveal())(new SendSubcontract($subcontract->getId()));

        $this->assertSame(SubcontractState::UNREACHABLE, $subcontract->getState());
        $this->assertSame('HTTP 401', $subcontract->getRejectionReason());
        $this->assertNull($subcontract->getDelivery()->getPickup()->getSubcontract());
        $this->assertHistory('unreachable', 'HTTP 401');
        $this->assertCount(1, array_filter($this->published, fn ($message) => $message instanceof SubcontractReturned));
    }

    public function testAServerErrorIsSentAgain(): void
    {
        $subcontract = $this->createSubcontract();

        // It may be down for a moment, or may have the request already: Messenger retries
        $client = $this->prophesize(SubcontractorClient::class);
        $client->send(Argument::cetera())->willThrow(new ServerException($this->response(502)));

        try {
            $this->createSendHandler($subcontract, $client->reveal())(new SendSubcontract($subcontract->getId()));
            $this->fail('The error should reach Messenger');
        } catch (ServerException) {
        }

        $this->assertSame(SubcontractState::PENDING, $subcontract->getState());
    }

    public function testNeverSendsASubcontractWeTookBack(): void
    {
        $subcontract = $this->createSubcontract();
        $subcontract->expire();

        $client = $this->prophesize(SubcontractorClient::class);
        $client->send(Argument::cetera())->shouldNotBeCalled();

        $this->createSendHandler($subcontract, $client->reveal())(new SendSubcontract($subcontract->getId()));
    }

    public function testExpiresASubcontractTheSubcontractorNeverReceived(): void
    {
        $subcontract = $this->createSubcontract();

        $client = $this->prophesize(SubcontractorClient::class);
        $client->withdraw(Argument::any())->shouldNotBeCalled();

        $this->createExpireHandler($subcontract, $client->reveal())(new ExpireSubcontract($subcontract->getId()));

        $this->assertSame(SubcontractState::EXPIRED, $subcontract->getState());
    }

    public function testWithdrawsAPendingRequestWhenItExpires(): void
    {
        $subcontract = $this->createSubcontract();
        $subcontract->received(42);

        $client = $this->prophesize(SubcontractorClient::class);
        $client->withdraw($subcontract)->shouldBeCalledOnce()->willReturn(['id' => 42, 'state' => 'withdrawn']);

        $this->createExpireHandler($subcontract, $client->reveal())(new ExpireSubcontract($subcontract->getId()));

        $this->assertSame(SubcontractState::EXPIRED, $subcontract->getState());
        $this->assertNull($subcontract->getDelivery()->getDropoff()->getSubcontract());
        $this->assertHistory('expired', null);
    }

    public function testARequestAcceptedBeforeItExpiredStaysAccepted(): void
    {
        $subcontract = $this->createSubcontract();
        $subcontract->received(42);

        $client = $this->prophesize(SubcontractorClient::class);
        $client->withdraw($subcontract)->willThrow(new RequestAlreadyAcceptedException('Coop B has already accepted'));

        $this->createExpireHandler($subcontract, $client->reveal())(new ExpireSubcontract($subcontract->getId()));

        $this->assertSame(SubcontractState::ACCEPTED, $subcontract->getState());
        $this->assertSame($subcontract, $subcontract->getDelivery()->getDropoff()->getSubcontract());
    }

    private function createSendHandler(Subcontract $subcontract, SubcontractorClient $client): SendSubcontractHandler
    {
        $payloadBuilder = $this->prophesize(RequestPayloadBuilder::class);
        $payloadBuilder->build($subcontract)->willReturn(['remoteId' => $subcontract->getId()]);

        return new SendSubcontractHandler(
            $this->createEntityManager($subcontract),
            $client,
            $payloadBuilder->reveal(),
            new SubcontractUpdater($this->createHistory(), new NullLogger()),
            new NullLogger(),
            $this->createLiveUpdates(),
            $this->createHistory(),
        );
    }

    private function createExpireHandler(Subcontract $subcontract, SubcontractorClient $client): ExpireSubcontractHandler
    {
        return new ExpireSubcontractHandler($this->createEntityManager($subcontract), $client, $this->createHistory(), new NullLogger());
    }

    private function createLiveUpdates(): LiveUpdates
    {
        $liveUpdates = $this->createMock(LiveUpdates::class);
        $liveUpdates->method('toDispatchers')->willReturnCallback(function ($message): void {
            $this->published[] = $message;
        });

        return $liveUpdates;
    }

    private function response(int $status): ResponseInterface
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => $status]));

        $response = $client->request('POST', 'https://b.coopcycle.org/api/subcontracting/requests');
        // Never read, it would throw when destroyed, in the middle of another test
        $response->getStatusCode();

        return $response;
    }

    private function createHistory(): SubcontractHistory
    {
        // Callbacks are bound to the prophecy, not to the test
        $history = &$this->history;
        $bus = $this->prophesize(MessageBusInterface::class);
        $bus->dispatch(Argument::type(TaskSubcontractReturned::class))->will(function ($args) use (&$history) {
            $history[] = $args[0];

            return new Envelope($args[0]);
        });

        return new SubcontractHistory($bus->reveal());
    }

    private function assertHistory(string $state, ?string $reason): void
    {
        $this->assertCount(2, $this->history, 'One line in the history of each task');
        foreach ($this->history as $event) {
            $this->assertSame(['subcontractor' => 'Coop B', 'state' => $state, 'notes' => $reason], $event->toPayload());
        }
    }

    private function createEntityManager(Subcontract $subcontract): EntityManagerInterface
    {
        $repository = $this->prophesize(EntityRepository::class);
        $repository->find($subcontract->getId())->willReturn($subcontract);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(Subcontract::class)->willReturn($repository->reveal());
        $entityManager->flush()->willReturn(null);

        return $entityManager->reveal();
    }

    private function createSubcontract(): Subcontract
    {
        $delivery = Delivery::create();

        return Subcontract::create(
            (new Subcontractor())->setName('Coop B')->setBaseUrl('https://b.coopcycle.org'),
            $delivery,
            array_values($delivery->getTasks()),
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07 09:30:00'),
        );
    }
}
