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
use AppBundle\Entity\TaskImage;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Photos added to a delivery we do for a contractor coop, in a real flush,
 * rolled back after each test.
 */
class ContractorImageSubscriberTest extends KernelTestCase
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

    public function testAPhotoAddedOnceTheTaskIsDoneIsSent(): void
    {
        [$request, $dropoff] = $this->createRequestWithDropoff(Task::STATUS_DONE);

        $this->attachImage($dropoff);

        $this->notifier->taskImages($request, $dropoff)->shouldHaveBeenCalledOnce();
    }

    public function testAPhotoUploadedFirstAndAttachedLaterIsSent(): void
    {
        [$request, $dropoff] = $this->createRequestWithDropoff(Task::STATUS_DONE);
        $image = $this->attachImage(null);
        $this->notifier->taskImages(Argument::cetera())->shouldNotHaveBeenCalled();

        // What AddImagesToTasks does
        $dropoff->addImages([$image]);
        $this->entityManager->flush();

        $this->notifier->taskImages($request, $dropoff)->shouldHaveBeenCalledOnce();
    }

    public function testAPhotoAddedBeforeGoesWithTheTask(): void
    {
        [, $dropoff] = $this->createRequestWithDropoff(Task::STATUS_DOING);

        $this->attachImage($dropoff);

        $this->notifier->taskImages(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testAPhotoAddedWhileCompletingGoesWithTheTask(): void
    {
        [, $dropoff] = $this->createRequestWithDropoff(Task::STATUS_DOING);

        $dropoff->setStatus(Task::STATUS_DONE);
        $this->attachImage($dropoff);

        $this->notifier->taskImages(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testNothingIsSentForOurOwnDeliveries(): void
    {
        $delivery = $this->createDelivery(false);
        $delivery->getDropoff()->setStatus(Task::STATUS_DONE);
        $this->entityManager->persist($delivery);
        $this->entityManager->flush();

        $this->attachImage($delivery->getDropoff());

        $this->notifier->taskImages(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    /**
     * @return array{0:SubcontractRequest,1:Task}
     */
    private function createRequestWithDropoff(string $status): array
    {
        $delivery = $this->createDelivery(true);
        $request = $this->createRequest($delivery, true);
        $delivery->getDropoff()->setStatus($status);
        $this->entityManager->flush();

        return [$request, $delivery->getDropoff()];
    }

    private function attachImage(?Task $task): TaskImage
    {
        $image = new TaskImage();
        $image->setImageName('photo.jpg');
        $image->setTask($task);
        (new \ReflectionProperty(TaskImage::class, 'createdAt'))->setValue($image, new \DateTime());

        $this->entityManager->persist($image);
        $this->entityManager->flush();

        return $image;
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
}
