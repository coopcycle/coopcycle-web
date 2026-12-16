<?php

declare(strict_types=1);

namespace Tests\AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractorRule;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Message\DeliveriesCreated;
use AppBundle\Message\DeliveryCreated;
use AppBundle\MessageHandler\Subcontracting\SendNewDeliveriesToSubcontractors;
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

class SendNewDeliveriesToSubcontractorsTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<SubcontractSender> */
    private ObjectProphecy $sender;

    private Store $store;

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

    public function testSkipsSubcontractorsWithoutRules(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', null);
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send(Argument::cetera())->shouldNotBeCalled();

        $this->createHandler([$subcontractor], [$delivery])->onDeliveryCreated(new DeliveryCreated($delivery));
    }

    public function testDoesNotSendADeliveryWeDoForAContractor(): void
    {
        $subcontractor = $this->createSubcontractor('Coop B', $this->store);
        $delivery = $this->createDelivery(1, $this->store);

        $this->sender->send(Argument::cetera())->shouldNotBeCalled();

        $this->createHandler([$subcontractor], [$delivery], requestBorn: [$delivery])
            ->onDeliveryCreated(new DeliveryCreated($delivery));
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

    /**
     * @param Subcontractor[] $subcontractors enabled ones, sorted by name
     * @param Delivery[] $deliveries
     * @param Delivery[] $requestBorn deliveries created from a contractor's request
     */
    private function createHandler(array $subcontractors, array $deliveries, bool $enabled = true, array $requestBorn = []): SendNewDeliveriesToSubcontractors
    {
        $subcontractorRepository = $this->prophesize(EntityRepository::class);
        $subcontractorRepository->findBy(['enabled' => true], ['name' => 'ASC'])->willReturn($subcontractors);

        $deliveryRepository = $this->prophesize(EntityRepository::class);
        $deliveryRepository->findBy(Argument::type('array'))->will(fn(array $args) => array_values(array_filter(
            $deliveries,
            fn(Delivery $delivery) => in_array($delivery->getId(), $args[0]['id'], true)
        )));

        // Callbacks are bound to the prophecy, not to the test
        $request = $this->prophesize(SubcontractRequest::class)->reveal();
        $requestRepository = $this->prophesize(EntityRepository::class);
        $requestRepository->findOneBy(Argument::type('array'))
            ->will(fn(array $args) => in_array($args[0]['delivery'], $requestBorn, true) ? $request : null);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(Subcontractor::class)->willReturn($subcontractorRepository->reveal());
        $entityManager->getRepository(Delivery::class)->willReturn($deliveryRepository->reveal());
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($requestRepository->reveal());

        return new SendNewDeliveriesToSubcontractors(
            $entityManager->reveal(),
            $this->sender->reveal(),
            new NullLogger(),
            $enabled,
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
