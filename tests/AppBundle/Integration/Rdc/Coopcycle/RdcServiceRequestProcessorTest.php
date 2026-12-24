<?php

declare(strict_types=1);

namespace Tests\AppBundle\Integration\Rdc\Coopcycle;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\DeliveryRepository;
use AppBundle\Entity\Store;
use AppBundle\Entity\Zone;
use AppBundle\Integration\Rdc\Api\RdcClientInterface;
use AppBundle\Integration\Rdc\Api\RdcServiceFacade;
use AppBundle\Integration\Rdc\Coopcycle\RdcServiceRequestMapper;
use AppBundle\Integration\Rdc\Coopcycle\RdcServiceRequestProcessor;
use AppBundle\Integration\Rdc\DTO\RdcApiServiceRequest;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\ZoneResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\IdentityTranslator;

class RdcServiceRequestProcessorTest extends TestCase
{
    private const LO_URI = 'https://bol-api.example.com/service-requests/f9b10095';

    private DeliveryRepository&MockObject $deliveryRepository;
    private DeliveryOrderManager&MockObject $deliveryOrderManager;
    private RdcServiceFacade&MockObject $serviceFacade;
    private RdcServiceRequestMapper&MockObject $mapper;
    private RdcServiceRequestProcessor $processor;

    protected function setUp(): void
    {
        $this->deliveryRepository = $this->createMock(DeliveryRepository::class);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->with(Delivery::class)->willReturn($this->deliveryRepository);

        $rdcClient = $this->createMock(RdcClientInterface::class);
        $rdcClient->method('getBaseUrl')->willReturn('https://bol-api.coopcycle.example.com');

        $this->deliveryOrderManager = $this->createMock(DeliveryOrderManager::class);
        $this->serviceFacade = $this->createMock(RdcServiceFacade::class);
        $this->serviceFacade->method('getRdcClient')->willReturn($rdcClient);
        $this->mapper = $this->createMock(RdcServiceRequestMapper::class);

        $this->processor = new RdcServiceRequestProcessor(
            $entityManager,
            $this->deliveryOrderManager,
            $this->serviceFacade,
            $this->mapper,
            $this->createMock(ZoneResolver::class),
            new NullLogger(),
            $this->createMock(CreateIncident::class),
            new IdentityTranslator(),
        );
    }

    public function testCreatesDeliveryAndRemembersBolIds(): void
    {
        $delivery = new Delivery();

        $this->deliveryRepository->method('findByLoUri')->with(self::LO_URI)->willReturn(null);
        $this->mapper->expects($this->once())->method('mapToDelivery')->willReturn($delivery);
        $this->deliveryOrderManager->expects($this->once())->method('createOrder');
        $this->serviceFacade->expects($this->once())->method('createService')->willReturn('svc-1');
        $this->serviceFacade->expects($this->once())->method('createActivity')->willReturn('act-1');
        $this->serviceFacade->expects($this->once())->method('linkActivityToService')->with('svc-1', 'act-1');
        $this->serviceFacade->expects($this->once())->method('notifyOriginNode');

        $result = $this->processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1);

        $this->assertSame($delivery, $result);
        $this->assertSame('svc-1', $delivery->getMetadata()['rdc']['service_id']);
        $this->assertSame('act-1', $delivery->getMetadata()['rdc']['activity_id']);
    }

    public function testRetryReusesDeliveryAndSkipsTheServiceAlreadyCreated(): void
    {
        $delivery = new Delivery();
        $delivery->setMetadata('rdc.service_id', 'svc-1');

        $this->deliveryRepository->method('findByLoUri')->with(self::LO_URI)->willReturn($delivery);
        $this->mapper->expects($this->never())->method('mapToDelivery');
        $this->deliveryOrderManager->expects($this->never())->method('createOrder');
        $this->serviceFacade->expects($this->never())->method('createService');
        $this->serviceFacade->expects($this->once())->method('createActivity')->willReturn('act-1');
        $this->serviceFacade->expects($this->once())->method('linkActivityToService')->with('svc-1', 'act-1');
        $this->serviceFacade->expects($this->once())->method('notifyOriginNode');

        $result = $this->processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1);

        $this->assertSame($delivery, $result);
        $this->assertSame('act-1', $delivery->getMetadata()['rdc']['activity_id']);
    }

    public function testRetryOnlyLinksAndNotifiesWhenBothIdsExist(): void
    {
        $delivery = new Delivery();
        $delivery->setMetadata('rdc.service_id', 'svc-1');
        $delivery->setMetadata('rdc.activity_id', 'act-1');

        $this->deliveryRepository->method('findByLoUri')->willReturn($delivery);
        $this->serviceFacade->expects($this->never())->method('createService');
        $this->serviceFacade->expects($this->never())->method('createActivity');
        $this->serviceFacade->expects($this->once())->method('linkActivityToService')->with('svc-1', 'act-1');
        $this->serviceFacade->expects($this->once())->method('notifyOriginNode');

        $this->processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1);
    }

    public function testFailureAfterServiceCreationKeepsItsIdForTheRetry(): void
    {
        $delivery = new Delivery();

        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($delivery);
        $this->serviceFacade->method('createService')->willReturn('svc-1');
        $this->serviceFacade->method('createActivity')->willThrowException(new \RuntimeException('BOL is down'));

        try {
            $this->processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1);
            $this->fail('The BOL failure should be rethrown, so that Messenger retries');
        } catch (\RuntimeException $e) {
            $this->assertSame('BOL is down', $e->getMessage());
        }

        $this->assertSame('svc-1', $delivery->getMetadata()['rdc']['service_id']);
        $this->assertArrayNotHasKey('activity_id', $delivery->getMetadata()['rdc']);
    }

    public function testBolCallsGoThroughTheStoreConnection(): void
    {
        $store = new Store();
        $store->setRdcConnectionId('BOL.MEMBER.OTHER_PROVIDER');

        $rdcClient = $this->createMock(RdcClientInterface::class);
        $rdcClient->method('getBaseUrl')->willReturn('https://bol.other-provider.example.com');

        $connectionFacade = $this->createMock(RdcServiceFacade::class);
        $connectionFacade->method('getRdcClient')->willReturn($rdcClient);

        $this->serviceFacade->expects($this->once())
            ->method('forConnection')
            ->with('BOL.MEMBER.OTHER_PROVIDER')
            ->willReturn($connectionFacade);

        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn(new Delivery());

        // Nothing goes through the default connection
        $this->serviceFacade->expects($this->never())->method('createService');
        $this->serviceFacade->expects($this->never())->method('notifyOriginNode');

        $connectionFacade->expects($this->once())->method('createService')->willReturn('svc-1');
        $connectionFacade->expects($this->once())->method('createActivity')->willReturn('act-1');
        $connectionFacade->expects($this->once())->method('linkActivityToService')->with('svc-1', 'act-1');
        $connectionFacade->expects($this->once())->method('notifyOriginNode');

        $this->processor->process($this->apiRequest(), $store, self::LO_URI, 1);
    }

    public function testRejectsAStoreWithoutConnection(): void
    {
        // No fallback on another connection: no delivery must be created.
        $this->mapper->expects($this->never())->method('mapToDelivery');
        $this->serviceFacade->expects($this->never())->method('forConnection');

        $this->expectException(\InvalidArgumentException::class);

        $this->processor->process($this->apiRequest(), new Store(), self::LO_URI, 1);
    }

    public function testRejectsAServiceRequestWithoutRequestor(): void
    {
        // A misconfigured provider: no delivery must be created.
        $this->mapper->expects($this->never())->method('mapToDelivery');
        $this->serviceFacade->expects($this->never())->method('createService');

        $this->expectException(\InvalidArgumentException::class);

        $this->processor->process(new RdcApiServiceRequest(), new Store(), self::LO_URI, 1);
    }

    public function testAServiceRequestOutsideThePostalCodesIsLeftUnanswered(): void
    {
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($this->delivery('69002', '69100'));
        $this->deliveryOrderManager->expects($this->never())->method('createOrder');
        $this->serviceFacade->expects($this->never())->method('createService');
        $this->serviceFacade->expects($this->never())->method('notifyOriginNode');

        $result = $this->processorWithArea(['postalCodes' => ['75', '92']])->process($this->apiRequest(), $this->store(), self::LO_URI, 1);

        $this->assertNull($result);
    }

    public function testAServiceRequestIsKeptWhenItsPickupOrItsDropoffMatches(): void
    {
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturnOnConsecutiveCalls(
            $this->delivery('41100', '75015'),
            $this->delivery('75015', '41100'),
        );
        $this->deliveryOrderManager->expects($this->exactly(2))->method('createOrder');
        $this->serviceFacade->method('createService')->willReturn('svc-1');
        $this->serviceFacade->method('createActivity')->willReturn('act-1');

        $processor = $this->processorWithArea(['postalCodes' => ['75']]);

        $this->assertNotNull($processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1));
        $this->assertNotNull($processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1));
    }

    public function testAServiceRequestWithNoPostalCodeAtAllIsKept(): void
    {
        // Geocoding failed and the request had none: the dispatcher reviews it
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($this->delivery(null, null));
        $this->deliveryOrderManager->expects($this->once())->method('createOrder');
        $this->serviceFacade->method('createService')->willReturn('svc-1');
        $this->serviceFacade->method('createActivity')->willReturn('act-1');

        $this->assertNotNull(
            $this->processorWithArea(['postalCodes' => ['75']])->process($this->apiRequest(), $this->store(), self::LO_URI, 1)
        );
    }

    public function testFilterOnPickupLeavesUnansweredARequestWhoseOnlyDropoffMatches(): void
    {
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($this->delivery('41100', '75015'));
        $this->deliveryOrderManager->expects($this->never())->method('createOrder');
        $this->serviceFacade->expects($this->never())->method('createService');

        $result = $this->processorWithArea(['postalCodes' => ['75'], 'filterOn' => 'pickup'])
            ->process($this->apiRequest(), $this->store(), self::LO_URI, 1);

        $this->assertNull($result);
    }

    public function testTheZoneDecidesForAGeocodedAddress(): void
    {
        // Postal code in the prefixes, but the coordinates are outside the zone
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturnOnConsecutiveCalls(
            $this->delivery('93100', '41100', [48.859, 2.380]),
            $this->delivery('75011', '41100', [48.862, 2.441]),
        );
        $this->deliveryOrderManager->expects($this->once())->method('createOrder');
        $this->serviceFacade->method('createService')->willReturn('svc-1');
        $this->serviceFacade->method('createActivity')->willReturn('act-1');

        $processor = $this->processorWithArea(
            ['zones' => ['/api/zones/1'], 'postalCodes' => ['93'], 'filterOn' => 'pickup'],
            ['/api/zones/1' => $this->montreuil()]
        );

        $this->assertNull($processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1));
        $this->assertNotNull($processor->process($this->apiRequest(), $this->store(), self::LO_URI, 1));
    }

    public function testThePlaceholderOfAnAddressNotFoundIsNotInTheZone(): void
    {
        // The instance itself is in its zone, the address is in Paris
        $delivery = $this->delivery('75019', '75020', [48.8638, 2.4483]);
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($delivery);
        $this->mapper->method('isNotFound')->willReturn(true);
        $this->deliveryOrderManager->expects($this->never())->method('createOrder');

        $area = ['zones' => ['/api/zones/1'], 'postalCodes' => ['93100']];
        $this->assertNull(
            $this->processorWithArea($area, ['/api/zones/1' => $this->montreuil()])
                ->process($this->apiRequest(), $this->store(), self::LO_URI, 1)
        );
    }

    public function testThePostalCodesAreTheFallbackWhenNoZoneExists(): void
    {
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($this->delivery('93100', '41100', [48.862, 2.441]));
        $this->deliveryOrderManager->expects($this->once())->method('createOrder');
        $this->serviceFacade->method('createService')->willReturn('svc-1');
        $this->serviceFacade->method('createActivity')->willReturn('act-1');

        $this->assertNotNull(
            $this->processorWithArea(['zones' => ['/api/zones/404'], 'postalCodes' => ['93'], 'filterOn' => 'pickup'])
                ->process($this->apiRequest(), $this->store(), self::LO_URI, 1)
        );
    }

    public function testNoZoneFoundAndNoPostalCodesKeepsNothing(): void
    {
        // Keeping everything would make every instance answer the same requests
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($this->delivery('93100', '93100', [48.862, 2.441]));
        $this->deliveryOrderManager->expects($this->never())->method('createOrder');
        $this->serviceFacade->expects($this->never())->method('createService');

        $result = $this->processorWithArea(['zones' => ['/api/zones/404']])
            ->process($this->apiRequest(), $this->store(), self::LO_URI, 1);

        $this->assertNull($result);
    }

    public function testAnUnknownFilterOnKeepsNothing(): void
    {
        $this->deliveryRepository->method('findByLoUri')->willReturn(null);
        $this->mapper->method('mapToDelivery')->willReturn($this->delivery('75015', '75015'));
        $this->deliveryOrderManager->expects($this->never())->method('createOrder');
        $this->serviceFacade->expects($this->never())->method('createService');

        $result = $this->processorWithArea(['postalCodes' => ['75'], 'filterOn' => 'both'])
            ->process($this->apiRequest(), $this->store(), self::LO_URI, 1);

        $this->assertNull($result);
    }

    /**
     * @param array<string,mixed> $area The zones, postalCodes and filterOn of the connection
     * @param array<string,Zone> $zones By IRI, the others are not found
     */
    private function processorWithArea(array $area, array $zones = []): RdcServiceRequestProcessor
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->with(Delivery::class)->willReturn($this->deliveryRepository);

        $zoneResolver = $this->createMock(ZoneResolver::class);
        $zoneResolver->method('resolve')->willReturnCallback(
            fn (array $iris) => array_values(array_filter(array_map(fn (string $iri) => $zones[$iri] ?? null, $iris)))
        );

        return new RdcServiceRequestProcessor(
            $entityManager,
            $this->deliveryOrderManager,
            $this->serviceFacade,
            $this->mapper,
            $zoneResolver,
            new NullLogger(),
            $this->createMock(CreateIncident::class),
            new IdentityTranslator(),
            ['BOL.MEMBER.PROVIDER' => $area],
        );
    }

    // A square around Montreuil (93100)
    private function montreuil(): Zone
    {
        $zone = new Zone();
        $zone->setGeoJSON([
            'type' => 'Polygon',
            'coordinates' => [[[2.42, 48.85], [2.48, 48.85], [2.48, 48.88], [2.42, 48.88], [2.42, 48.85]]],
        ]);

        return $zone;
    }

    /**
     * @param ?array{0:float,1:float} $pickupLatLng The geocoder's, null when it failed
     */
    private function delivery(?string $pickupPostalCode, ?string $dropoffPostalCode, ?array $pickupLatLng = null): Delivery
    {
        $delivery = new Delivery();

        $pickupAddress = new Address();
        $pickupAddress->setPostalCode($pickupPostalCode);
        if (!is_null($pickupLatLng)) {
            $pickupAddress->setGeo(new GeoCoordinates($pickupLatLng[0], $pickupLatLng[1]));
        }
        $delivery->getPickup()->setAddress($pickupAddress);

        $dropoffAddress = new Address();
        $dropoffAddress->setPostalCode($dropoffPostalCode);
        $delivery->getDropoff()->setAddress($dropoffAddress);

        return $delivery;
    }

    /**
     * A store whose connection is the facade under test.
     */
    private function store(): Store
    {
        $this->serviceFacade->method('forConnection')->with('BOL.MEMBER.PROVIDER')->willReturnSelf();

        $store = new Store();
        $store->setRdcConnectionId('BOL.MEMBER.PROVIDER');

        return $store;
    }

    private function apiRequest(): RdcApiServiceRequest
    {
        return new RdcApiServiceRequest(requestor: ['legalEntityName' => 'REQUESTOR']);
    }
}
