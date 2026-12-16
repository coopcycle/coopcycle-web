<?php

declare(strict_types=1);

namespace Tests\AppBundle\Controller\Api;

use AppBundle\Controller\Api\SubcontractingEventController;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use AppBundle\Service\Subcontracting\EventSignature;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class SubcontractingEventControllerTest extends TestCase
{
    use ProphecyTrait;

    private const EVENT_ID = '6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21';

    // ----------------------------------------------------------------------
    // A TASK.DONE EVENT, AS COOP B SENDS IT
    // ----------------------------------------------------------------------

    private const BODY = <<<'JSON'
        {"id":"6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21","type":"task.done","subcontract":"%s","occurredAt":"2026-12-07T11:42:00+01:00","data":{"ref":"a.coopcycle.org/tasks/2","at":"2026-12-07T11:42:00+01:00","notes":"Left with the concierge","images":[]}}
        JSON;

    private Subcontract $subcontract;
    private ObjectProphecy $entityManager;
    private ObjectProphecy $events;
    private ObjectProphecy $messageBus;

    protected function setUp(): void
    {
        $this->subcontract = $this->createSubcontract();

        $subcontracts = $this->prophesize(EntityRepository::class);
        $subcontracts->find(Argument::any())->willReturn(null);
        $subcontracts->find($this->subcontract->getId())->willReturn($this->subcontract);

        $this->events = $this->prophesize(EntityRepository::class);
        $this->events->find(self::EVENT_ID)->willReturn(null);

        $this->entityManager = $this->prophesize(EntityManagerInterface::class);
        $this->entityManager->getRepository(Subcontract::class)->willReturn($subcontracts->reveal());
        $this->entityManager->getRepository(SubcontractEvent::class)->willReturn($this->events->reveal());
        $this->entityManager->persist(Argument::any())->willReturn(null);
        $this->entityManager->flush()->willReturn(null);

        $this->messageBus = $this->prophesize(MessageBusInterface::class);
        $this->messageBus->dispatch(Argument::any())->will(fn (array $args): Envelope => new Envelope($args[0]));
    }

    public function testStoresASignedEventAndAppliesItLater(): void
    {
        $body = $this->body();

        $response = $this->post($body, EventSignature::sign($body, $this->subcontract->getSubcontractor()->getEventSecret()));

        $this->assertSame(202, $response->getStatusCode());
        $this->entityManager->persist(Argument::that(fn (SubcontractEvent $event): bool =>
            self::EVENT_ID === $event->getId()
            && 'task.done' === $event->getType()
            && $this->subcontract === $event->getSubcontract()
            && 'Left with the concierge' === $event->getData()['notes']
        ))->shouldHaveBeenCalled();
        $this->messageBus->dispatch(new ApplySubcontractEvent(self::EVENT_ID))->shouldHaveBeenCalled();
    }

    public function testRefusesAnEventSignedWithAnotherSecret(): void
    {
        $body = $this->body();

        $response = $this->post($body, EventSignature::sign($body, 'the secret of another coop'));

        $this->assertSame(401, $response->getStatusCode());
        $this->messageBus->dispatch(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testRefusesAnUnsignedEvent(): void
    {
        $response = $this->post($this->body(), null);

        $this->assertSame(401, $response->getStatusCode());
        $this->messageBus->dispatch(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testRefusesAnEventChangedAfterItWasSigned(): void
    {
        $signature = EventSignature::sign($this->body(), $this->subcontract->getSubcontractor()->getEventSecret());

        $response = $this->post(str_replace('task.done', 'task.failed', $this->body()), $signature);

        $this->assertSame(401, $response->getStatusCode());
    }

    public function testAnEventForAnUnknownSubcontractIsNotFound(): void
    {
        $body = sprintf(self::BODY, '0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01');

        $response = $this->post($body, EventSignature::sign($body, 'any'));

        $this->assertSame(404, $response->getStatusCode());
    }

    /**
     * @dataProvider invalidBodyProvider
     */
    public function testRefusesAnInvalidEvent(string $body): void
    {
        $response = $this->post($body, EventSignature::sign($body, $this->subcontract->getSubcontractor()->getEventSecret()));

        $this->assertSame(400, $response->getStatusCode());
        $this->messageBus->dispatch(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function invalidBodyProvider(): array
    {
        return [
            'not json' => ['task.done'],
            'no id' => ['{"type":"task.done","subcontract":"0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01","occurredAt":"2026-12-07T11:42:00+01:00"}'],
            'not a uuid' => ['{"id":"1","type":"task.done","subcontract":"0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01","occurredAt":"2026-12-07T11:42:00+01:00"}'],
            'not a date' => ['{"id":"6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21","type":"task.done","subcontract":"0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01","occurredAt":"yesterday"}'],
        ];
    }

    public function testAnEventReceivedTwiceIsAppliedOnce(): void
    {
        $this->events->find(self::EVENT_ID)->willReturn(
            new SubcontractEvent(self::EVENT_ID, $this->subcontract, 'task.done', new \DateTime(), [])
        );
        $body = $this->body();

        $response = $this->post($body, EventSignature::sign($body, $this->subcontract->getSubcontractor()->getEventSecret()));

        // Accepted, so the subcontractor stops retrying
        $this->assertSame(202, $response->getStatusCode());
        $this->entityManager->persist(Argument::any())->shouldNotHaveBeenCalled();
        $this->messageBus->dispatch(Argument::any())->shouldNotHaveBeenCalled();
    }

    private function body(): string
    {
        return sprintf(self::BODY, $this->subcontract->getId());
    }

    private function post(string $body, ?string $signature): JsonResponse
    {
        $request = Request::create('/api/subcontracting/events', 'POST', content: $body);
        if (!is_null($signature)) {
            $request->headers->set(EventSignature::HEADER, $signature);
        }

        $controller = new SubcontractingEventController(
            $this->entityManager->reveal(),
            $this->messageBus->reveal(),
            new NullLogger(),
        );

        return $controller->receiveAction($request);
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
