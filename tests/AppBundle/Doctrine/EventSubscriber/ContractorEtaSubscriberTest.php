<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\User;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The ETA of a delivery we do for a contractor coop, as it changes in a real
 * flush: TaskEtaSubscriber computes it, then the contractor is told.
 * Every leg takes 10 minutes, rolled back after each test.
 */
class ContractorEtaSubscriberTest extends KernelTestCase
{
    use ProphecyTrait;

    private ?EntityManagerInterface $entityManager;
    private ObjectProphecy $notifier;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $container = self::getContainer();

        $routing = $this->prophesize(RoutingInterface::class);
        $routing->route(Argument::cetera())->will(function (array $coordinates) {
            return ['routes' => [['legs' => array_fill(0, count($coordinates) - 1, ['duration' => 600])]]];
        });
        $routing->getDistance(Argument::cetera())->willReturn(1000);
        $routing->getDuration(Argument::cetera())->willReturn(600);
        $routing->getPolyline(Argument::cetera())->willReturn('');
        $container->set('routing_service', $routing->reveal());

        $this->notifier = $this->prophesize(ContractorNotifier::class);
        $container->set(ContractorNotifier::class, $this->notifier->reveal());

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        Carbon::setTestNow(Carbon::parse('2026-12-04 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        $this->entityManager->close();
        $this->entityManager = null;

        parent::tearDown();
    }

    public function testTheContractorGetsTheEtaWhenWeAssignItsDelivery(): void
    {
        $delivery = $this->createDelivery(true);
        $request = $this->createRequest($delivery, true);

        $this->assign($delivery->getDropoff());

        $this->notifier->taskEta($request, $delivery->getDropoff())->shouldHaveBeenCalledOnce();
        $this->assertNotNull($delivery->getDropoff()->getEta());
    }

    public function testTheContractorIsToldWhenThereIsNoEtaAnymore(): void
    {
        $delivery = $this->createDelivery(true);
        $request = $this->createRequest($delivery, true);
        $this->assign($delivery->getDropoff());

        $delivery->getDropoff()->unassign();
        $this->entityManager->flush();

        $this->notifier->taskEta($request, $delivery->getDropoff())->shouldHaveBeenCalledTimes(2);
        $this->assertNull($delivery->getDropoff()->getEta());
    }

    public function testNothingIsSentBeforeTheRequestIsAccepted(): void
    {
        $delivery = $this->createDelivery(true);
        $this->createRequest($delivery, false);

        $this->assign($delivery->getDropoff());

        $this->notifier->taskEta(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testNothingIsSentForOurOwnDeliveries(): void
    {
        $delivery = $this->createDelivery(false);
        $this->entityManager->persist($delivery);
        $this->entityManager->flush();

        $this->assign($delivery->getDropoff());

        $this->notifier->taskEta(Argument::cetera())->shouldNotHaveBeenCalled();
        $this->assertNotNull($delivery->getDropoff()->getEta());
    }

    private function createDelivery(bool $forAContractor): Delivery
    {
        $delivery = Delivery::create();
        foreach ($delivery->getTasks() as $i => $task) {
            $address = new Address();
            $address->setStreetAddress('48, Rue de Rivoli, 75004 Paris, France');
            $address->setGeo(new GeoCoordinates(48.855, 2.352 + $i / 100));
            $task->setAddress($address);
            $task->setAfter(new \DateTime('2026-12-04 08:00:00'));
            $task->setBefore(new \DateTime('2026-12-04 12:00:00'));
            if ($forAContractor) {
                $task->setMetadata(SubcontractRequest::TASK_REF_METADATA, sprintf('z.coopcycle.org/tasks/%d', $i + 1));
            }
        }

        return $delivery;
    }

    private function createRequest(Delivery $delivery, bool $accepted): SubcontractRequest
    {
        $store = new Store();
        $store->setName('Coop Z');

        $contractor = (new Contractor())
            ->setBaseUrl('https://z.coopcycle.org')
            ->setEventSecret('s3cr3t')
            ->setStore($store);

        $request = SubcontractRequest::create($contractor, 'remote-1', [], 1250, ['z.coopcycle.org'], new \DateTimeImmutable('+30 minutes'));
        if ($accepted) {
            $request->accept($delivery);
        }

        $this->entityManager->persist($delivery);
        $this->entityManager->persist($store);
        $this->entityManager->persist($contractor);
        $this->entityManager->persist($request);
        $this->entityManager->flush();

        // Pending, the request has no delivery yet: link it as accepting would
        if (!$accepted) {
            (new \ReflectionProperty(SubcontractRequest::class, 'delivery'))->setValue($request, $delivery);
            $this->entityManager->flush();
        }

        return $request;
    }

    private function assign(Task $task): void
    {
        // Other tests may leave their couriers behind
        $username = uniqid('eta_');

        /** @var User $courier */
        $courier = self::getContainer()->get(UserManipulator::class)
            ->create($username, '123456', sprintf('%s@demo.coopcycle.org', $username), true, false);

        // The list exists before the task is assigned, or TaskSubscriber creates another one
        $taskList = new TaskList();
        $taskList->setCourier($courier);
        $taskList->setDate(new \DateTime('2026-12-04'));
        $this->entityManager->persist($taskList);
        $this->entityManager->flush();

        $taskList->appendTask($task);
        $this->entityManager->flush();
    }
}
