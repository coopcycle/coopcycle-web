<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Task;
use AppBundle\Entity\User;
use AppBundle\Enum\SubcontractingPriceMode;
use AppBundle\Message\Subcontracting\ExpireSubcontract;
use AppBundle\Message\Subcontracting\SendSubcontract;
use AppBundle\Service\Subcontracting\Exception\SubcontractNotAllowedException;
use AppBundle\Service\Subcontracting\Exception\UnpricedDeliveryException;
use AppBundle\Service\Subcontracting\SubcontractSender;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

class SubcontractSenderTest extends TestCase
{
    use ProphecyTrait;

    public function testSendsAShareOfOurPriceBeforeTax(): void
    {
        // SET UP
        $delivery = $this->createDelivery(1000);
        $subcontractor = $this->createSubcontractor()->setSharePercent(80);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->persist(Argument::type(Subcontract::class))->shouldBeCalledOnce();
        $entityManager->flush()->shouldBeCalledOnce();

        $messages = [];
        $messageBus = $this->prophesize(MessageBusInterface::class);
        $messageBus->dispatch(Argument::cetera())->will(function ($args) use (&$messages) {
            $messages[] = [$args[0], $args[1] ?? []];

            return new Envelope($args[0]);
        });

        // SEND
        $subcontract = $this->createSender($entityManager, $messageBus->reveal())
            ->send($delivery, $subcontractor, new \DateTimeImmutable('2026-12-07 09:00:00'));

        $this->assertSame(800, $subcontract->getPrice());
        $this->assertSame(['a.coopcycle.org'], $subcontract->getChain());
        $this->assertEquals(new \DateTimeImmutable('2026-12-07 09:30:00'), $subcontract->getExpiresAt());
        $this->assertSame($subcontract, $delivery->getDropoff()->getSubcontract());

        $this->assertInstanceOf(SendSubcontract::class, $messages[0][0]);
        $this->assertSame($subcontract->getId(), $messages[0][0]->getSubcontractId());
        $this->assertInstanceOf(ExpireSubcontract::class, $messages[1][0]);
        $this->assertEquals([new DelayStamp(30 * 60 * 1000)], $messages[1][1]);
    }

    public function testSendsNoPriceWhenTheSubcontractorPricesTheDelivery(): void
    {
        $subcontractor = $this->createSubcontractor()->setPriceMode(SubcontractingPriceMode::SUBCONTRACTOR_PRICING);

        $subcontract = $this->createSender()->send($this->createDelivery(1000), $subcontractor, new \DateTimeImmutable());

        $this->assertNull($subcontract->getPrice());
    }

    public function testAnUnpricedDeliveryIsNotSentAndOpensAnIncident(): void
    {
        $delivery = $this->createDelivery(0);

        $createIncident = $this->prophesize(CreateIncident::class);
        $createIncident->__invoke(Argument::that(fn(Incident $incident) =>
            $incident->getTask() === $delivery->getPickup()
            && 'PRICE_REVIEW_NEEDED' === $incident->getFailureReasonCode()
            && 'subcontracting.incident.unpriced' === $incident->getTitle()
        ), null)->shouldBeCalledOnce()->willReturnArgument(0);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->persist(Argument::any())->shouldNotBeCalled();

        $this->expectException(UnpricedDeliveryException::class);
        $this->expectExceptionMessage('has no price');

        // In subcontractor pricing too: we must not owe for a delivery we may not bill
        $subcontractor = $this->createSubcontractor()->setPriceMode(SubcontractingPriceMode::SUBCONTRACTOR_PRICING);

        $this->createSender($entityManager, null, $createIncident->reveal())
            ->send($delivery, $subcontractor, new \DateTimeImmutable());
    }

    public function testADeliveryWithoutOrderIsUnpriced(): void
    {
        $delivery = Delivery::create();

        $this->expectException(UnpricedDeliveryException::class);

        $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());
    }

    public function testADeliveryIsOnlyHandedOverOnce(): void
    {
        $delivery = $this->createDelivery(1000);
        $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());

        $this->expectException(SubcontractNotAllowedException::class);
        $this->expectExceptionMessage('is already handed to a subcontractor');

        $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());
    }

    public function testADeliveryCancelledAtTheSubcontractorIsRefusedAsNotToDo(): void
    {
        $delivery = $this->createDelivery(1000);
        $subcontract = $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());
        $subcontract->accept(new \DateTimeImmutable());
        $delivery->getPickup()->setStatus(Task::STATUS_CANCELLED);
        $subcontract->cancel($delivery->getPickup());

        try {
            $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());
            $this->fail('The delivery was sent again');
        } catch (SubcontractNotAllowedException $e) {
            $this->assertSame(SubcontractNotAllowedException::STARTED, $e->getReason());
        }
    }

    public function testAnAssignedDeliveryIsNotHandedOver(): void
    {
        $delivery = $this->createDelivery(1000);
        $delivery->getPickup()->assignTo(new User());

        $this->expectException(SubcontractNotAllowedException::class);
        $this->expectExceptionMessage('has tasks that are assigned or no longer to do');

        $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());
    }

    public function testADeliveryWithAnAddressToReviewIsNotHandedOver(): void
    {
        $delivery = $this->createDelivery(1000);
        $this->reportAddressToReview($delivery->getDropoff());

        $this->expectException(SubcontractNotAllowedException::class);
        $this->expectExceptionMessage('has an address to review');

        $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());
    }

    public function testADeliveryWhoseAddressWasReviewedIsHandedOver(): void
    {
        $delivery = $this->createDelivery(1000);
        $this->reportAddressToReview($delivery->getDropoff())->setStatus(Incident::STATUS_CLOSED);

        $subcontract = $this->createSender()->send($delivery, $this->createSubcontractor(), new \DateTimeImmutable());

        $this->assertSame(800, $subcontract->getPrice());
    }

    private function reportAddressToReview(Task $task): Incident
    {
        $incident = new Incident();
        $incident->setTask($task);
        $incident->setFailureReasonCode('ADDRESS_REVIEW_NEEDED');
        $task->getIncidents()->add($incident);

        return $incident;
    }

    public function testADeliveryWeDoForAContractorGoesFurtherWithItsChain(): void
    {
        $request = $this->createRequest(['z.coopcycle.org']);

        $subcontract = $this->createSender(request: $request)
            ->send($this->createDelivery(1000), $this->createSubcontractor(), new \DateTimeImmutable());

        $this->assertSame(['z.coopcycle.org', 'a.coopcycle.org'], $subcontract->getChain());
    }

    public function testADeliveryIsNotSentBackToACoopItWentThrough(): void
    {
        $request = $this->createRequest(['b.coopcycle.org', 'z.coopcycle.org']);

        try {
            $this->createSender(request: $request)
                ->send($this->createDelivery(1000), $this->createSubcontractor(), new \DateTimeImmutable());
            $this->fail('The delivery went back to a coop it came through');
        } catch (SubcontractNotAllowedException $e) {
            $this->assertSame(SubcontractNotAllowedException::LOOP, $e->getReason());
        }
    }

    public function testADisabledSubcontractorGetsNothing(): void
    {
        $this->expectException(SubcontractNotAllowedException::class);
        $this->expectExceptionMessage('Subcontractor "Coop B" is disabled');

        $this->createSender()->send($this->createDelivery(1000), $this->createSubcontractor()->setEnabled(false), new \DateTimeImmutable());
    }

    /**
     * @param ObjectProphecy<EntityManagerInterface>|null $entityManager
     * @param SubcontractRequest|null $request the contractor's request the delivery comes from
     */
    private function createSender(
        ?ObjectProphecy $entityManager = null,
        ?MessageBusInterface $messageBus = null,
        ?CreateIncident $createIncident = null,
        ?SubcontractRequest $request = null,
    ): SubcontractSender {
        if (is_null($entityManager)) {
            $entityManager = $this->prophesize(EntityManagerInterface::class);
            $entityManager->persist(Argument::any())->willReturn(null);
            $entityManager->flush()->willReturn(null);
        }

        $requestRepository = $this->prophesize(EntityRepository::class);
        $requestRepository->findOneBy(Argument::type('array'))->willReturn($request);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($requestRepository->reveal());

        if (is_null($messageBus)) {
            $bus = $this->prophesize(MessageBusInterface::class);
            $bus->dispatch(Argument::cetera())->will(fn($args) => new Envelope($args[0]));
            $messageBus = $bus->reveal();
        }

        if (is_null($createIncident)) {
            $create = $this->prophesize(CreateIncident::class);
            $create->__invoke(Argument::cetera())->willReturnArgument(0);
            $createIncident = $create->reveal();
        }

        $translator = $this->prophesize(TranslatorInterface::class);
        $translator->trans(Argument::cetera())->willReturnArgument(0);

        return new SubcontractSender(
            $entityManager->reveal(),
            $messageBus,
            $createIncident,
            $translator->reveal(),
            new NullLogger(),
            'a.coopcycle.org',
        );
    }

    /**
     * @param string[] $chain
     */
    private function createRequest(array $chain): SubcontractRequest
    {
        $contractor = new Contractor();

        return SubcontractRequest::create($contractor, 'remote', [], 1250, $chain, new \DateTimeImmutable('+30 minutes'));
    }

    private function createSubcontractor(): Subcontractor
    {
        return (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.org')
            ->setSharePercent(80);
    }

    /**
     * @param int $total in cents, before tax
     */
    private function createDelivery(int $total): Delivery
    {
        $order = $this->prophesize(Order::class);
        $order->getItemsTotalExcludingTax()->willReturn($total);

        $delivery = Delivery::create();
        $delivery->setOrder($order->reveal());

        return $delivery;
    }
}
