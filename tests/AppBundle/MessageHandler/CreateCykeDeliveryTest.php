<?php

namespace Tests\AppBundle\MessageHandler;

use AppBundle\Address\StreetAddressParser;
use AppBundle\Entity\Address;
use AppBundle\Entity\Cyke\Delivery as CykeDelivery;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Package;
use AppBundle\Entity\Store;
use AppBundle\Entity\Task;
use AppBundle\Message\DeliveryCreated;
use AppBundle\MessageHandler\CreateCykeDelivery;
use AppBundle\Service\SettingsManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CreateCykeDeliveryTest extends TestCase
{
    use ProphecyTrait;

    private $entityManager;
    private $deliveryRepository;
    private $cykeDeliveryRepository;
    private $settingsManager;
    private $mockResponse;
    private $client;

    public function setUp(): void
    {
        $this->mockResponse = new MockResponse(json_encode(['id' => 'cyke-1']), ['http_code' => 200]);
        $this->client = new MockHttpClient($this->mockResponse, 'https://cyke.example.com/');

        $this->entityManager = $this->prophesize(EntityManagerInterface::class);
        $this->deliveryRepository = $this->prophesize(ObjectRepository::class);
        $this->cykeDeliveryRepository = $this->prophesize(ObjectRepository::class);

        $this->entityManager
            ->getRepository(Delivery::class)
            ->willReturn($this->deliveryRepository->reveal());
        $this->entityManager
            ->getRepository(CykeDelivery::class)
            ->willReturn($this->cykeDeliveryRepository->reveal());
        $this->entityManager->persist(Argument::any())->willReturn(null);
        $this->entityManager->flush()->willReturn(null);

        $this->settingsManager = $this->prophesize(SettingsManager::class);
        $this->settingsManager->get('phone_number')->willReturn(null);
    }

    private function createHandler(bool $cykeEnabled = true): CreateCykeDelivery
    {
        return new CreateCykeDelivery(
            $this->client,
            $this->entityManager->reveal(),
            PhoneNumberUtil::getInstance(),
            $this->settingsManager->reveal(),
            new StreetAddressParser($this->createLibpostalClient()),
            $cykeEnabled
        );
    }

    /**
     * Replays what http://libpostal.coopcycle.org/parse answers for the
     * formatted address used by these tests.
     */
    private function createLibpostalClient(): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url): ResponseInterface {

            $this->assertStringContainsString('/parse', $url);

            return new MockResponse(json_encode([
                ['label' => 'house_number', 'value' => '64'],
                ['label' => 'road', 'value' => 'rue alexandre dumas'],
                ['label' => 'postcode', 'value' => '75011'],
                ['label' => 'city', 'value' => 'paris'],
                ['label' => 'country', 'value' => 'france'],
            ]), ['http_code' => 200]);
        }, 'http://libpostal.example.com/');
    }

    private function createStore(): Store
    {
        $store = new Store();
        $store->setCykeUserEmail('agency@example.com');
        $store->setCykeUserToken('secret-token');
        $store->setCykePackageTypeId('42');

        return $store;
    }

    private function createDelivery(Store $store, ?Task $dropoff = null): Delivery
    {
        $pickup = new Task();
        $pickup->setType(Task::TYPE_PICKUP);
        $pickup->setAddress($this->createAddress('Jane Roe', 'Zimp Warehouse'));
        $pickup->setAfter(new \DateTime('+1 day 08:00'));

        if (null === $dropoff) {
            $dropoff = new Task();
            $dropoff->setType(Task::TYPE_DROPOFF);
        }

        $dropoff->setAddress($this->createAddress('John Doe', 'Zimp Company'));
        $dropoff->setAfter(new \DateTime('+1 day 08:00'));

        $delivery = new Delivery();
        $delivery->setTasks([$pickup, $dropoff]);
        $delivery->setStore($store);

        return $delivery;
    }

    private function createAddress(string $name, string $company): Address
    {
        $address = new Address();
        // The geocoder stores a *formatted* address, postal code and city included.
        $address->setStreetAddress('64 Rue Alexandre Dumas, 75011 Paris, France');
        $address->setPostalCode('75011');
        $address->setAddressLocality('Paris');
        $address->setName($name);
        $address->setCompany($company);

        return $address;
    }

    private function sendAndDecodePayload(Delivery $delivery): array
    {
        $handler = $this->createHandler();

        $deliveryMessage = $this->prophesize(Delivery::class);
        $deliveryMessage->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn($delivery);
        $this->cykeDeliveryRepository
            ->findOneBy(['delivery' => $delivery])
            ->willReturn(null);

        $handler->__invoke(new DeliveryCreated($deliveryMessage->reveal()));

        $this->assertEquals(1, $this->client->getRequestsCount());

        return json_decode($this->mockResponse->getRequestOptions()['body'], true);
    }

    public function testDoesNothingWhenCykeIsDisabled(): void
    {
        $handler = $this->createHandler(cykeEnabled: false);

        $delivery = $this->prophesize(Delivery::class);
        $delivery->getId()->willReturn(1);

        $handler->__invoke(new DeliveryCreated($delivery->reveal()));

        $this->assertEquals(0, $this->client->getRequestsCount());
    }

    public function testDoesNothingWhenDeliveryIsNotFound(): void
    {
        $handler = $this->createHandler();

        $delivery = $this->prophesize(Delivery::class);
        $delivery->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn(null);

        $handler->__invoke(new DeliveryCreated($delivery->reveal()));

        $this->assertEquals(0, $this->client->getRequestsCount());
    }

    public function testDoesNothingWhenStoreIsNotCykeEnabled(): void
    {
        $handler = $this->createHandler();

        $store = new Store();
        // No cykeUserEmail/cykeUserToken/cykePackageTypeId set: isCykeEnabled() is false
        $delivery = $this->createDelivery($store);

        $deliveryMessage = $this->prophesize(Delivery::class);
        $deliveryMessage->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn($delivery);

        $handler->__invoke(new DeliveryCreated($deliveryMessage->reveal()));

        $this->assertEquals(0, $this->client->getRequestsCount());
    }

    public function testDoesNothingWhenAlreadySentToCyke(): void
    {
        $handler = $this->createHandler();

        $store = $this->createStore();
        $delivery = $this->createDelivery($store);

        $deliveryMessage = $this->prophesize(Delivery::class);
        $deliveryMessage->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn($delivery);
        $this->cykeDeliveryRepository
            ->findOneBy(['delivery' => $delivery])
            ->willReturn(new CykeDelivery());

        $handler->__invoke(new DeliveryCreated($deliveryMessage->reveal()));

        $this->assertEquals(0, $this->client->getRequestsCount());
    }

    public function testSendsDefaultQuantityOfOneWhenDropoffHasNoPackages(): void
    {
        $handler = $this->createHandler();

        $store = $this->createStore();
        $delivery = $this->createDelivery($store);

        $deliveryMessage = $this->prophesize(Delivery::class);
        $deliveryMessage->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn($delivery);
        $this->cykeDeliveryRepository
            ->findOneBy(['delivery' => $delivery])
            ->willReturn(null);

        $handler->__invoke(new DeliveryCreated($deliveryMessage->reveal()));

        $this->assertEquals(1, $this->client->getRequestsCount());

        $body = json_decode($this->mockResponse->getRequestOptions()['body'], true);

        $this->assertEquals([
            [
                'package_type_id' => 42,
                'amount' => 1,
            ],
        ], $body['packages']);
    }

    public function testSendsStreetAddressWithoutPostalCodeAndCity(): void
    {
        $handler = $this->createHandler();

        $store = $this->createStore();
        $delivery = $this->createDelivery($store);

        $deliveryMessage = $this->prophesize(Delivery::class);
        $deliveryMessage->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn($delivery);
        $this->cykeDeliveryRepository
            ->findOneBy(['delivery' => $delivery])
            ->willReturn(null);

        $handler->__invoke(new DeliveryCreated($deliveryMessage->reveal()));

        $this->assertEquals(1, $this->client->getRequestsCount());

        $body = json_decode($this->mockResponse->getRequestOptions()['body'], true);

        $this->assertSame('64 Rue Alexandre Dumas', $body['dropoff']['place']['address']);
        $this->assertSame('75011', $body['dropoff']['place']['postal_code']);
        $this->assertSame('Paris', $body['dropoff']['place']['city']);
    }

    public function testSendsActualPackageQuantityWhenDropoffHasPackages(): void
    {
        $handler = $this->createHandler();

        $store = $this->createStore();

        $dropoff = new Task();
        $dropoff->setType(Task::TYPE_DROPOFF);

        $box = new Package();
        $box->setName('CARTON');
        $box->setShortCode('CA');

        // Mirrors ImportFromPoint::addPackageToTask, which is what actually
        // populates dropoff packages for EDIFACT-imported deliveries.
        $dropoff->addPackageWithQuantity($box, 5);

        $delivery = $this->createDelivery($store, $dropoff);

        $deliveryMessage = $this->prophesize(Delivery::class);
        $deliveryMessage->getId()->willReturn(1);

        $this->deliveryRepository->find(1)->willReturn($delivery);
        $this->cykeDeliveryRepository
            ->findOneBy(['delivery' => $delivery])
            ->willReturn(null);

        $handler->__invoke(new DeliveryCreated($deliveryMessage->reveal()));

        $this->assertEquals(1, $this->client->getRequestsCount());

        $body = json_decode($this->mockResponse->getRequestOptions()['body'], true);

        $this->assertEquals([
            [
                'package_type_id' => 42,
                'amount' => 5,
            ],
        ], $body['packages']);
    }

    public function testSendsTheDropoffOnlyByDefault(): void
    {
        $store = $this->createStore();

        $body = $this->sendAndDecodePayload($this->createDelivery($store));

        $this->assertArrayHasKey('dropoff', $body);
        $this->assertArrayNotHasKey('pickup', $body);
        $this->assertSame('John Doe', $body['dropoff']['place']['recipient_name']);
    }

    public function testSendsThePickupOnlyWhenConfigured(): void
    {
        $store = $this->createStore();
        $store->setCykeTaskTypes([Store::CYKE_TASK_TYPE_PICKUP]);

        $body = $this->sendAndDecodePayload($this->createDelivery($store));

        $this->assertArrayHasKey('pickup', $body);
        $this->assertArrayNotHasKey('dropoff', $body);
        $this->assertSame('Jane Roe', $body['pickup']['place']['recipient_name']);
        $this->assertSame('Zimp Warehouse', $body['pickup']['place']['company_name']);
    }

    public function testSendsBothPickupAndDropoffWhenConfigured(): void
    {
        $store = $this->createStore();
        $store->setCykeTaskTypes([
            Store::CYKE_TASK_TYPE_PICKUP,
            Store::CYKE_TASK_TYPE_DROPOFF,
        ]);

        $body = $this->sendAndDecodePayload($this->createDelivery($store));

        $this->assertSame('Jane Roe', $body['pickup']['place']['recipient_name']);
        $this->assertSame('John Doe', $body['dropoff']['place']['recipient_name']);

        // Packages still come from the dropoff, the only task CoopCycle populates.
        $this->assertEquals([
            [
                'package_type_id' => 42,
                'amount' => 1,
            ],
        ], $body['packages']);
    }

    public function testSendsThePickupPackagesForPickupOnlyStores(): void
    {
        $store = $this->createStore();
        $store->setCykeTaskTypes([Store::CYKE_TASK_TYPE_PICKUP]);

        $delivery = $this->createDelivery($store);

        $box = new Package();
        $box->setName('CARTON');
        $box->setShortCode('CA');
        $delivery->getPickup()->addPackageWithQuantity($box, 3);

        $body = $this->sendAndDecodePayload($delivery);

        $this->assertEquals([
            [
                'package_type_id' => 42,
                'amount' => 3,
            ],
        ], $body['packages']);
    }
}
