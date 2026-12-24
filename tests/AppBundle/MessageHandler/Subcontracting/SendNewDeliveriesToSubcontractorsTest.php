<?php

declare(strict_types=1);

namespace Tests\AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractorRule;
use AppBundle\Message\DeliveriesCreated;
use AppBundle\Message\DeliveryCreated;
use AppBundle\Message\Subcontracting\CheckDeliveryTaken;
use AppBundle\MessageHandler\Subcontracting\SendNewDeliveriesToSubcontractors;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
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

class SendNewDeliveriesToSubcontractorsTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<SubcontractSender> */
    private ObjectProphecy $sender;

    private Store $store;

    /** @var CheckDeliveryTaken[] */
    private array $checks = [];

    public function setUp(): void
    {
        $this->sender = $this->prophesize(SubcontractSender::class);
        $this->store = new Store();
    }

    public function testSendsADeliveryThatMatchesARule(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send($delivery, $subcontractor, Argument::type(\DateTimeInterface::class))
            ->willReturn($this->prophesize(Subcontract::class)->reveal())
            ->shouldBeCalledOnce();

        $this->createHandler([$subcontractor], [$delivery])->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    public function testDoesNotSendADeliveryThatMatchesNoRule(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', new Store());
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send(Argument::cetera())->shouldNotBeCalled();

        $this->createHandler([$subcontractor], [$delivery])->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    public function testDoesNothingWhenSubcontractingIsDisabled(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send(Argument::cetera())->shouldNotBeCalled();

        $this->createHandler([$subcontractor], [$delivery], enabled: false)->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    public function testSendsToTheFirstMatchingSubcontractorByName(): void
    {
        // The repository returns them sorted by name
        $coopB = $this->createSubcontractor('Coop B', $this->store);
        $coopC = $this->createSubcontractor('Coop C', $this->store);
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send($delivery, $coopB, Argument::any())
            ->willReturn($this->prophesize(Subcontract::class)->reveal())
            ->shouldBeCalledOnce();
        $this->sender->send($delivery, $coopC, Argument::any())->shouldNotBeCalled();

        $this->createHandler([$coopB, $coopC], [$delivery])->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    public function testLeavesADeliveryDoneAgainToADispatcher(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $retry = $this->createDelivery(2, $this->store);
        $retry->setMetadata(DeliveryRetrier::RETRY_OF_METADATA, 1);

        $this->sender->send(Argument::cetera())->shouldNotBeCalled();

        $this->createHandler([$subcontractor], [$retry])->onDeliveryCreated(new DeliveryCreated($retry));
    }

    public function testSkipsSubcontractorsWithoutRules(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', null);
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send(Argument::cetera())->shouldNotBeCalled();

        $this->createHandler([$subcontractor], [$delivery])->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    public function testSendsEachDeliveryOfABatch(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $first = $this->createDelivery(1, $this->store);
        $second = $this->createDelivery(2, new Store());
        $third = $this->createDelivery(3, $this->store);

        $subcontract = $this->prophesize(Subcontract::class)->reveal();
        $this->sender->send($first, $subcontractor, Argument::any())->willReturn($subcontract)->shouldBeCalledOnce();
        $this->sender->send($second, Argument::cetera())->shouldNotBeCalled();
        $this->sender->send($third, $subcontractor, Argument::any())->willReturn($subcontract)->shouldBeCalledOnce();

        $this->createHandler([$subcontractor], [$first, $second, $third])
            ->onDeliveriesCreated(new DeliveriesCreated([$first, $second, $third]));
    }

    public function testKeepsGoingWhenADeliveryCannotBeSent(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $unpriced = $this->createDelivery(1, $this->store);
        $started = $this->createDelivery(2, $this->store);
        $other = $this->createDelivery(3, $this->store);

        $this->sender->send($unpriced, Argument::cetera())->willThrow(new UnpricedDeliveryException('no price'));
        $this->sender->send($started, Argument::cetera())
            ->willThrow(new SubcontractNotAllowedException(SubcontractNotAllowedException::STARTED, 'started'));
        $this->sender->send($other, $subcontractor, Argument::any())
            ->willReturn($this->prophesize(Subcontract::class)->reveal())
            ->shouldBeCalledOnce();

        $this->createHandler([$subcontractor], [$unpriced, $started, $other])
            ->onDeliveriesCreated(new DeliveriesCreated([$unpriced, $started, $other]));
    }

    public function testACentralNodeSignalsTheDeliveriesThatStay(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $sent = $this->createDelivery(1, $this->store);
        $noRule = $this->createDelivery(2, new Store());
        $unpriced = $this->createDelivery(3, $this->store);
        $toReview = $this->createDelivery(4, $this->store);
        $retry = $this->createDelivery(5, $this->store);
        $retry->setMetadata(DeliveryRetrier::RETRY_OF_METADATA, 1);

        $this->sender->send($sent, Argument::cetera())->willReturn($this->prophesize(Subcontract::class)->reveal());
        $this->sender->send($unpriced, Argument::cetera())->willThrow(new UnpricedDeliveryException('no price'));
        $this->sender->send($toReview, Argument::cetera())
            ->willThrow(new SubcontractNotAllowedException(SubcontractNotAllowedException::ADDRESS_REVIEW, 'to review'));

        $deliveries = [$sent, $noRule, $unpriced, $toReview, $retry];
        $this->createHandler([$subcontractor], $deliveries, centralNode: true)
            ->onDeliveriesCreated(new DeliveriesCreated($deliveries));

        $this->assertEquals([
            new CheckDeliveryTaken(2, 'subcontracting.untaken.no_rule'),
            new CheckDeliveryTaken(3, 'subcontracting.incident.unpriced', ['%subcontractor%' => 'Coop B']),
            new CheckDeliveryTaken(4, 'subcontracting.send.error.address_review', ['%subcontractor%' => 'Coop B']),
            new CheckDeliveryTaken(5, 'subcontracting.untaken.retry'),
        ], $this->checks);
    }

    public function testACentralNodeWithoutSubcontractorsSignalsEveryDelivery(): void
    {
        $delivery = $this->createDelivery(1, $this->store);

        $this->createHandler([], [$delivery], centralNode: true)->onDeliveryCreated(new DeliveryCreated($delivery));

        $this->assertEquals([new CheckDeliveryTaken(1, 'subcontracting.untaken.no_rule')], $this->checks);
    }

    public function testTheOtherInstancesDoNotSignalTheirOwnDeliveries(): void
    {
        $delivery = $this->createDelivery(1, new Store());

        $this->createHandler([$this->createSubcontractor('Coop B', $this->store)], [$delivery])
            ->onDeliveryCreated(new DeliveryCreated($delivery));

        $this->assertEmpty($this->checks);
    }

    /**
     * @param Subcontractor[] $subcontractors enabled ones, sorted by name
     * @param Delivery[] $deliveries
     */
    private function createHandler(array $subcontractors, array $deliveries, bool $enabled = true, bool $centralNode = false): SendNewDeliveriesToSubcontractors
    {
        $subcontractorRepository = $this->prophesize(EntityRepository::class);
        $subcontractorRepository->findBy(['enabled' => true], ['name' => 'ASC'])->willReturn($subcontractors);

        $deliveryRepository = $this->prophesize(EntityRepository::class);
        $deliveryRepository->findBy(Argument::type('array'))->will(fn(array $args) => array_values(array_filter(
            $deliveries,
            fn(Delivery $delivery) => in_array($delivery->getId(), $args[0]['id'], true)
        )));

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(Subcontractor::class)->willReturn($subcontractorRepository->reveal());
        $entityManager->getRepository(Delivery::class)->willReturn($deliveryRepository->reveal());

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->checks[] = $message;

            return new Envelope($message);
        });

        return new SendNewDeliveriesToSubcontractors(
            $entityManager->reveal(),
            $this->sender->reveal(),
            new NullLogger(),
            $bus,
            $enabled,
            $centralNode,
        );
    }

    /**
     * @param Store|null $store the store of its rule, or no rule at all
     */
    private function createSubcontractor(string $name, ?Store $store): Subcontractor
    {
        $subcontractor = (new Subcontractor())
            ->setName($name)
            ->setBaseUrl('https://b.coopcycle.org')
            ->setClientId('client')
            ->setClientSecret('secret');

        if (null !== $store) {
            $rule = (new SubcontractorRule())->setStores([$store]);
            $rule->setSubcontractor($subcontractor);
            $subcontractor->addRule($rule);
        }

        return $subcontractor;
    }

    private function createDelivery(int $id, Store $store): Delivery
    {
        $delivery = new Delivery();
        $delivery->setStore($store);

        $property = new \ReflectionProperty(Delivery::class, 'id');
        $property->setValue($delivery, $id);

        return $delivery;
    }
}
