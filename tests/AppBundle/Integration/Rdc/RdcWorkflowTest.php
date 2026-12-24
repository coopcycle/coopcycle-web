<?php

declare(strict_types=1);

namespace Tests\AppBundle\Integration\Rdc;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\DeliveryRepository;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Package;
use AppBundle\Entity\PackageSet;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Enum\SubcontractState;
use AppBundle\Fixtures\DatabasePurger;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\Geocoder;
use AppBundle\Service\RoutingInterface;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use AppBundle\Service\Subcontracting\Exception\SubcontractPickedUpException;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use AppBundle\Service\Subcontracting\SubcontractEventApplier;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use AppBundle\Service\TaskManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * The whole RDC workflow, from the requestor's webhook to the BOL calls, with
 * the BOL nodes and their Keycloak played by FakeBol:
 *
 * - a service request becomes a delivery, a BOL service and its transport
 *   activity, then the requestor's service request is approved;
 * - a cancelled delivery cancels the service and the activity, then the
 *   requestor's service request;
 * - a delivered delivery finishes them with its proof of delivery;
 * - an incident is reported on them with its reason;
 * - all the same when a subcontractor does the delivery;
 * - a delivery done again after failing there goes on with the same service;
 * - the goods become the packages the connection maps them to.
 *
 * Run on a collection: the courier picks goods up at a third party (with its
 * SHIPPER contact) and brings them to the requestor's partner. The other
 * shapes of service request extend this test with their own fixture.
 */
class RdcWorkflowTest extends WebTestCase
{
    private const CONNECTION = 'BOL.MEMBER.PROVIDER';
    private const OUR_NODE = 'https://bol-api.coopcycle.test';
    private const OUR_MEMBER = 'BOL.MEMBER.COOPCYCLE';
    private const SECRET = 'rdc-test-secret';

    /** The REQUESTOR_LABEL_ID of the fixture, which becomes the external reference */
    protected const LABEL = 'C-26-1234-1';

    /** The cardboard parcels of the fixture */
    protected const CARTONS = 6;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private FakeBol $bol;
    private SubcontractorClient&MockObject $subcontractorClient;
    private Store $store;
    private Package $carton;
    private string $loUri;
    private bool $addressesAreFound = true;

    /** @var array<string, array{0: mixed, 1: mixed}> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setEnv('RDC_ENABLED', '1');
        $this->setEnv('RDC_CONNECTIONS', (string) json_encode([
            self::CONNECTION => [
                'enabled' => true,
                'name' => 'Provider',
                'webhookSecret' => self::SECRET,
                // The first package of the purged database, created below
                'packageMapping' => ['PARCEL/CARDBOARD' => '/api/packages/1'],
                'instanceBaseUrl' => self::OUR_NODE,
                'memberProvider' => 'COOPCYCLE',
                'keycloakBaseUrl' => 'https://keycloak.coopcycle.test',
                'keycloakRealm' => 'COOPCYCLE',
                'keycloakClientId' => 'COOPCYCLE',
                'keycloakClientSecret' => 'secret',
                'keycloakUsername' => 'coopcycle',
                'keycloakPassword' => 'password',
                'aclAuthorizations' => [['memberIdentifier' => self::CONNECTION, 'mode' => 'READ']],
                // Our login on the requestor's node, to answer its service requests
                'remoteKeycloakRealm' => 'REQUESTOR',
                'remoteKeycloakClientId' => 'COOPCYCLE',
                'remoteKeycloakClientSecret' => 'secret',
                'remoteKeycloakUsername' => 'coopcycle',
                'remoteKeycloakPassword' => 'password',
                'remoteMemberProvider' => 'COOPCYCLE',
            ],
        ]));

        $this->client = static::createClient();
        // Keep the same container, hence the same database transaction, between requests
        $this->client->disableReboot();

        $container = static::getContainer();

        $this->bol = new FakeBol();
        /** @var MockHttpClient $httpClient */
        $httpClient = $container->get('rdc_client_mock');
        $httpClient->setResponseFactory($this->bol);

        $this->subcontractorClient = $this->createMock(SubcontractorClient::class);
        $container->set(SubcontractorClient::class, $this->subcontractorClient);

        // No geocoding or routing service in the tests
        $geocoder = $this->createMock(Geocoder::class);
        $geocoder->method('geocode')->willReturnCallback(function (string $value) {
            if (!$this->addressesAreFound) {
                return null;
            }

            $address = new Address();
            $address->setStreetAddress($value);
            $address->setGeo(new GeoCoordinates(45.764, 4.835));

            return $address;
        });
        $container->set(Geocoder::class, $geocoder);

        $routing = $this->createMock(RoutingInterface::class);
        $routing->method('getDistance')->willReturn(0);
        $routing->method('getDuration')->willReturn(0);
        $routing->method('getPolyline')->willReturn('');
        $container->set('routing_service', $routing);

        $this->entityManager = $container->get(EntityManagerInterface::class);

        // What creating a delivery order needs: the settings, the channels, the
        // taxes and the on-demand delivery product
        $purger = $container->get(DatabasePurger::class);
        $purger->purge();
        $purger->resetSequences();
        $container->get('fidry_alice_data_fixtures.loader.doctrine')->load([
            __DIR__.'/../../../../fixtures/ORM/settings_mandatory.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_channels.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_taxation.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_products.yml',
        ], $_SERVER);

        $this->entityManager->getConnection()->beginTransaction();

        $packageSet = new PackageSet();
        $packageSet->setName('RDC workflow');
        $this->carton = new Package();
        $this->carton->setName('Carton');
        $this->carton->setDescription('Carton');
        $this->carton->setColor('#000000');
        $this->carton->setShortCode('CA');
        $this->carton->setAverageVolumeUnits(1);
        $this->carton->setMaxVolumeUnits(1);
        $packageSet->addPackage($this->carton);
        $this->entityManager->persist($packageSet);
        $this->entityManager->persist($this->carton);

        $this->store = new Store();
        $this->store->setName('RDC workflow');
        $this->store->setRdcConnectionId(self::CONNECTION);
        $this->store->setPackageSet($packageSet);
        $this->entityManager->persist($this->store);
        $this->entityManager->flush();
        $this->assertSame(1, $this->carton->getId(), 'The packageMapping of the connection names the first package');

        // Unique, so that the webhook idempotency claim of a previous run doesn't skip it
        $this->loUri = sprintf('https://bol-api.requestor.test/service-requests/%s', uniqid('sr-'));
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        foreach ($this->previousEnv as $name => [$server, $env]) {
            $this->restoreEnv($name, $server, $env);
        }

        parent::tearDown();
    }

    public function testAServiceRequestBecomesADeliveryAndABolService(): void
    {
        $delivery = $this->receiveServiceRequest();

        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $serviceUri = sprintf('%s/services/%s', self::OUR_NODE, $serviceId);

        // The delivery is in the store of the connection, and remembers the BOL objects
        $this->assertSame($this->store, $delivery->getStore());
        $this->assertSame($serviceId, $delivery->getMetadata()['rdc']['service_id']);
        $this->assertSame($activityId, $delivery->getMetadata()['rdc']['activity_id']);
        $this->assertSame(static::LABEL, $delivery->getExternalReference());

        // The duplicate event is skipped: one service, one activity
        $this->assertSame([
            'POST /services',
            'POST /activities',
            sprintf('PATCH /services/%s', $serviceId),
            sprintf('POST %s/change-requests', $this->loPath()),
        ], $this->bol->summary());

        $this->assertCallsUseTheLoginOfTheirNode();

        [$service, $activity, $link, $changeRequest] = $this->bol->calls();

        // The service, on our node, for the requestor
        $this->assertStringStartsWith(self::OUR_NODE, $service['url']);
        $this->assertSame(['source' => 'true', 'id' => $serviceId], $service['query']);
        $this->assertSame(['legalEntityName' => 'REQUESTOR'], $service['body']['requestor']);
        $this->assertSame(
            [sprintf('X-BOL-ACL-authorizations: %s', json_encode([['memberIdentifier' => self::CONNECTION, 'mode' => 'READ']]))],
            $service['headers']['x-bol-acl-authorizations']
        );

        // Its transport activity
        $this->assertSame($activityId, $activity['query']['id']);
        $this->assertSame(['uri' => $serviceUri], $activity['body']['relatedObject']);
        $this->assertSame('TRANSPORT', $activity['body']['activityType']);

        // The service references the activity
        $this->assertSame(
            [['uri' => sprintf('%s/activities/%s', self::OUR_NODE, $activityId)]],
            $link['body']['scheduledActivities']
        );

        // The requestor's service request is approved and linked to the service
        $this->assertSame(sprintf('%s/change-requests?source=true', $this->loUri), $changeRequest['url']);
        $this->assertSame(1, $changeRequest['body']['logisticsObjectRevision']);
        $this->assertSame(self::OUR_MEMBER, $changeRequest['body']['requestorMemberIdentifier']);
        $this->assertSame(sprintf('Service livraison %s accepté', $serviceId), $changeRequest['body']['description']);
        $operations = $this->operationsByPath($changeRequest['body']);
        $this->assertSame('APPROVED', $operations['/responseStatus']);
        $this->assertSame(['uri' => $serviceUri], $operations['/service']);
    }

    public function testAnAddressThatIsNotFoundIsLeftToADispatcher(): void
    {
        $this->addressesAreFound = false;

        $delivery = $this->receiveServiceRequest();

        // Answered as usual: the review is ours, the requestor doesn't get it
        $this->assertCount(4, $this->bol->calls());

        foreach ($delivery->getTasks() as $task) {
            // Where the instance is, with the address as the requestor wrote it
            $this->assertEqualsWithDelta(48.857498, $task->getAddress()->getGeo()->getLatitude(), 0.01);
            $this->assertNotEmpty($task->getAddress()->getStreetAddress());

            $incidents = static::getContainer()->get(EntityManagerInterface::class)
                ->getRepository(Incident::class)->findBy(['task' => $task]);
            $reviews = array_values(array_filter(
                $incidents,
                fn (Incident $incident) => Incident::ADDRESS_REVIEW_NEEDED === $incident->getFailureReasonCode()
            ));
            $this->assertCount(1, $reviews);
            $this->assertSame(
                $task->getAddress()->getStreetAddress(),
                $reviews[0]->getMetadata()[0]['transporter_address']
            );
        }
    }

    public function testTheGoodsBecomePackagesOfTheDropoff(): void
    {
        $delivery = $this->receiveServiceRequest();

        $this->assertSame(static::CARTONS, $delivery->getDropoff()->getQuantityForPackage($this->carton));
        $this->assertFalse($delivery->getPickup()->hasPackages());
        $this->assertSame(
            [['containerType' => 'PARCEL', 'containerSubtype' => 'CARDBOARD', 'quantity' => static::CARTONS]],
            $delivery->getMetadata()['rdc']['goods']
        );
    }

    public function testACancelledDeliveryCancelsTheServiceAndTheServiceRequest(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $this->bol->forget();

        $this->taskManager()->cancel($delivery->getPickup());
        $this->entityManager->flush();

        $this->assertSame([
            sprintf('PATCH /services/%s', $serviceId),
            sprintf('PATCH /activities/%s', $activityId),
            sprintf('GET %s', $this->loPath()),
            sprintf('POST %s/change-requests', $this->loPath()),
        ], $this->bol->summary());

        [$service, $activity, $read, $changeRequest] = $this->bol->calls();

        // Only the status: nothing happened on the spot, so no location nor time
        $this->assertSame(['executionStatus' => 'CANCELLED'], $service['body']);
        $this->assertSame(['executionStatus' => 'CANCELLED'], $activity['body']);

        // The requestor's service request is cancelled at the revision just read
        $this->assertSame($this->loUri, $read['url']);
        $this->assertSame(sprintf('%s/change-requests?source=true', $this->loUri), $changeRequest['url']);
        $this->assertSame(FakeBol::REVISION, $changeRequest['body']['logisticsObjectRevision']);
        $this->assertSame(self::OUR_MEMBER, $changeRequest['body']['requestorMemberIdentifier']);
        $this->assertSame('CANCELLED', $this->operationsByPath($changeRequest['body'])['/responseStatus']);
        $this->assertSame(sprintf('Service livraison %s annulé', $serviceId), $changeRequest['body']['description']);
        $this->assertCallsUseTheLoginOfTheirNode();
    }

    public function testARequestorCancellationCancelsTheDelivery(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $this->bol->forget();

        // The requestor cancels its service request on its node
        $results = $this->sendServiceRequestEvent('update', 2, 'CANCELLED');
        $this->assertSame(['queued'], array_column($results, 'status'));

        $delivery = $this->findDelivery();
        $this->assertSame('cancelled', $delivery->getOrder()->getState());
        foreach ($delivery->getTasks() as $task) {
            $this->assertSame(Task::STATUS_CANCELLED, $task->getStatus());
        }

        // Our service and activity follow...
        $this->assertSame(['executionStatus' => 'CANCELLED'], $this->bol->find('PATCH', sprintf('/services/%s', $serviceId))[0]['body']);
        $this->assertSame(['executionStatus' => 'CANCELLED'], $this->bol->find('PATCH', sprintf('/activities/%s', $activityId))[0]['body']);

        // ...but the requestor's node isn't called: it made the cancellation
        foreach ($this->bol->calls() as $call) {
            $this->assertStringStartsWith(self::OUR_NODE, $call['url']);
        }
    }

    public function testARequestorCancellationStopsTheSubcontractor(): void
    {
        $subcontract = $this->subcontract($this->receiveServiceRequest());

        $this->subcontractorClient->expects($this->once())->method('cancel');

        $this->sendServiceRequestEvent('update', 2, 'CANCELLED');

        $delivery = $this->findDelivery();
        $this->assertSame('cancelled', $delivery->getOrder()->getState());
        $this->assertSame(Task::STATUS_CANCELLED, $delivery->getPickup()->getStatus());
        $this->assertSame(SubcontractState::CANCELLED, $this->findSubcontract($subcontract)->getState());
    }

    public function testARequestorCancellationTheSubcontractorRefusesIsLeftToADispatcher(): void
    {
        $subcontract = $this->subcontract($this->receiveServiceRequest());
        $this->bol->forget();

        $this->subcontractorClient->method('cancel')->willThrowException(new SubcontractPickedUpException());

        $this->sendServiceRequestEvent('update', 2, 'CANCELLED');
        // The requestor changes something else afterwards
        $this->sendServiceRequestEvent('update', 3, 'CANCELLED');

        $delivery = $this->findDelivery();
        $this->assertNotSame('cancelled', $delivery->getOrder()->getState());
        $this->assertNotSame(Task::STATUS_CANCELLED, $delivery->getPickup()->getStatus());
        $this->assertSame(SubcontractState::ACCEPTED, $this->findSubcontract($subcontract)->getState());

        // One incident for our dispatchers, that the requestor doesn't get
        $incidents = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Incident::class)->findBy(['task' => $delivery->getPickup()]);
        $this->assertCount(1, $incidents);
        $this->assertSame('CANCELLATION_REVIEW_NEEDED', $incidents[0]->getFailureReasonCode());
        $this->assertStringContainsString('Coop B', (string) $incidents[0]->getDescription());
        $this->assertSame([], $this->bol->calls());
    }

    public function testAFailureAtTheSubcontractorIsReported(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $subcontract = $this->subcontract($delivery);

        $this->applySubcontractEvent($subcontract, 'task.done', $delivery->getPickup());
        $this->bol->forget();
        $this->applySubcontractEvent($subcontract, 'task.failed', $delivery->getDropoff(), ['failureReasonCode' => 'WEATHER']);

        $this->assertSame([
            sprintf('POST /services/%s/events', $serviceId),
            sprintf('POST /activities/%s/events', $activityId),
        ], $this->bol->summary());

        foreach ($this->bol->calls() as $call) {
            $this->assertSame('ISSUE', $call['body']['domain']);
            $this->assertSame('NOT_DELIVERED', $call['body']['code']);
            $this->assertSame('WEATHER', $call['body']['reasonCode']);
        }
    }

    public function testARetriedDeliveryFinishesTheSameService(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());

        $retry = $this->retryAfterFailedPickup($delivery);

        // The dropoff left on the failed delivery was cancelled, without a word to the requestor
        $this->assertSame(Task::STATUS_CANCELLED, $delivery->getDropoff()->getStatus());
        $this->assertSame([], $this->bol->calls());

        $this->assertSame(static::LABEL, $retry->getExternalReference());

        // The retry can fail and be done again too
        $retry = $this->retryAfterFailedPickup($retry);

        $this->taskManager()->markAsDone($retry->getPickup());
        $this->entityManager->flush();
        $this->taskManager()->markAsDone($retry->getDropoff());
        $this->entityManager->flush();

        foreach ([sprintf('/services/%s', $serviceId), sprintf('/activities/%s', $activityId)] as $path) {
            $statuses = array_column(array_column($this->bol->find('PATCH', $path), 'body'), 'executionStatus');
            $this->assertSame(['STARTED', 'FINISHED'], array_values(array_unique($statuses)), $path);
        }
        foreach ($this->bol->calls() as $call) {
            $this->assertMatchesRegularExpression(
                sprintf('#/(services/%s|activities/%s)(/|\?|$)#', $serviceId, preg_quote($activityId, '#')),
                $call['url']
            );
        }
    }

    public function testARequestorCancellationReachesTheRetry(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $retry = $this->retryAfterFailedPickup($delivery);

        $this->sendServiceRequestEvent('update', 2, 'CANCELLED');

        $cancelled = $this->findDelivery();
        $this->assertSame($retry->getId(), $cancelled->getId());
        $this->assertSame(Task::STATUS_CANCELLED, $cancelled->getPickup()->getStatus());
        $this->assertSame(
            ['executionStatus' => 'CANCELLED'],
            $this->bol->find('PATCH', sprintf('/services/%s', $serviceId))[0]['body']
        );
    }

    public function testOtherServiceRequestUpdatesAreIgnored(): void
    {
        $delivery = $this->receiveServiceRequest();
        $this->bol->forget();

        $this->sendServiceRequestEvent('update', 2, 'REQUESTED');

        $delivery = $this->findDelivery();
        $this->assertNotSame('cancelled', $delivery->getOrder()->getState());
        $this->assertSame([], $this->bol->calls());
    }

    public function testADeliveredDeliveryFinishesTheServiceWithItsProofOfDelivery(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $this->bol->forget();

        // Picked up: the service and the activity start
        $this->taskManager()->markAsDone($delivery->getPickup());
        $this->entityManager->flush();

        $this->assertSame('STARTED', $this->bol->find('PATCH', sprintf('/services/%s', $serviceId))[0]['body']['executionStatus']);
        $this->assertSame('STARTED', $this->bol->find('PATCH', sprintf('/activities/%s', $activityId))[0]['body']['executionStatus']);
        $this->assertSame(
            ['SERVICE_STARTED', 'DEPARTURE'],
            array_map(fn (array $call) => $call['body']['code'], $this->bol->find('POST', sprintf('/services/%s/events', $serviceId)))
        );
        $this->bol->forget();

        // Delivered with a photo: the service finishes with the proof of delivery
        $dropoff = $delivery->getDropoff();
        $image = new TaskImage();
        $image->setImageName('proof-of-delivery.jpg');
        // Both sides, as the upload does: addImage() alone saves an image without task
        $image->setTask($dropoff);
        $dropoff->addImage($image);
        // Uploaded before the dropoff is marked as done, as in the app
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        $this->taskManager()->markAsDone($dropoff);
        $this->entityManager->flush();

        $finished = $this->bol->find('PATCH', sprintf('/services/%s', $serviceId))[0]['body'];
        $this->assertSame('FINISHED', $finished['executionStatus']);
        $this->assertSame('Déchargement', $finished['endLocation']['action']['actionName']);
        $this->assertCount(1, $finished['documents']);
        $this->assertSame('PROOF_OF_DELIVERY', $finished['documents'][0]['documentSubtype']);
        $this->assertStringEndsWith('/proof-of-delivery.jpg', $finished['documents'][0]['cmsUri']);

        $this->assertSame('FINISHED', $this->bol->find('PATCH', sprintf('/activities/%s', $activityId))[0]['body']['executionStatus']);

        $serviceEvents = $this->bol->find('POST', sprintf('/services/%s/events', $serviceId));
        $this->assertNotEmpty($serviceEvents);
        foreach ($serviceEvents as $event) {
            $this->assertSame('PROOF_OF_DELIVERY', $event['body']['documents'][0]['documentSubtype']);
        }

        // Nothing is sent to the requestor's node: it follows our service
        foreach ($this->bol->calls() as $call) {
            $this->assertStringStartsWith(self::OUR_NODE, $call['url']);
        }
        $this->assertCallsUseTheLoginOfTheirNode();
    }

    public function testAnIncidentIsReportedOnTheServiceAndItsActivityWithItsReason(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $this->bol->forget();

        // The courier found the parcel damaged, and took a photo of it
        $dropoff = $delivery->getDropoff();
        $this->attachPhoto($dropoff, 'damaged-parcel.jpg');
        $this->reportIncident($dropoff, 'DAMAGED');

        $this->assertSame([
            sprintf('POST /services/%s/events', $serviceId),
            sprintf('POST /activities/%s/events', $activityId),
        ], $this->bol->summary());

        foreach ($this->bol->calls() as $call) {
            $this->assertSame('ISSUE', $call['body']['domain']);
            $this->assertSame('ITEM_DAMAGED', $call['body']['code']);
            $this->assertSame('TRANSPORT_DAMAGE', $call['body']['reasonCode']);
            $this->assertCount(1, $call['body']['documents']);
            $this->assertStringEndsWith('/damaged-parcel.jpg', $call['body']['documents'][0]['cmsUri']);
        }
        $this->assertCallsUseTheLoginOfTheirNode();
    }

    public function testABackOfficeReviewIsKeptFromTheRequestor(): void
    {
        $delivery = $this->receiveServiceRequest();
        $this->bol->forget();

        // It isn't about the execution: the requestor would read it as a failed delivery
        $this->reportIncident($delivery->getPickup(), 'PRICE_REVIEW_NEEDED');

        $this->assertSame([], $this->bol->calls());
    }

    public function testAnIncidentOnThePickupSaysTheGoodsWereNotCollected(): void
    {
        $delivery = $this->receiveServiceRequest();
        $serviceId = (string) $delivery->getId();
        $activityId = sprintf('%d.transport', $delivery->getPickup()->getId());
        $this->bol->forget();

        // A reason with no incident code of its own: the code says what didn't happen
        $this->reportIncident($delivery->getPickup(), 'WEATHER');

        $this->assertSame([
            sprintf('POST /services/%s/events', $serviceId),
            sprintf('POST /activities/%s/events', $activityId),
        ], $this->bol->summary());

        foreach ($this->bol->calls() as $call) {
            $this->assertSame('NOT_COLLECTED', $call['body']['code']);
            $this->assertSame('WEATHER', $call['body']['reasonCode']);
        }
    }

    public function testAnIncidentOnADeliveryOutsideRdcStaysHere(): void
    {
        // A delivery of a store without RDC connection: there's no BOL service to report it on
        $store = new Store();
        $store->setName('Without RDC');
        $this->entityManager->persist($store);

        $delivery = new Delivery();
        $delivery->setStore($store);
        foreach ($delivery->getTasks() as $task) {
            $address = new Address();
            $address->setStreetAddress('1 place Bellecour, 69002 Lyon');
            $address->setGeo(new GeoCoordinates(45.757, 4.832));
            $task->setAddress($address);
            $task->setAfter(new \DateTime('2026-11-06 08:00:00'));
            $task->setBefore(new \DateTime('2026-11-06 18:00:00'));
        }
        $this->entityManager->persist($delivery);
        $this->entityManager->flush();

        $this->reportIncident($delivery->getDropoff(), 'DAMAGED');

        $this->assertSame([], $this->bol->calls());
    }

    protected function serviceRequestFixture(): string
    {
        return 'service_request_collection.json';
    }

    protected function receiveServiceRequest(): Delivery
    {
        // Shaped like the webhooks the BOL sends in production: the service
        // request has its id but no uri, and comes twice in the same call.
        $results = $this->sendServiceRequestEvent('create', 1, 'REQUESTED', twice: true);
        $this->assertSame(['queued', 'queued'], array_column($results, 'status'));

        $delivery = $this->findDelivery();
        $this->assertNotNull($delivery, 'The service request should have become a delivery');

        return $delivery;
    }

    /**
     * As POST /api/incidents does
     */
    private function reportIncident(Task $task, string $failureReasonCode): void
    {
        $incident = new Incident();
        $incident->setTask($task);
        $incident->setFailureReasonCode($failureReasonCode);

        static::getContainer()->get(CreateIncident::class)($incident, null);
    }

    private function attachPhoto(Task $task, string $name): void
    {
        $image = new TaskImage();
        $image->setImageName($name);
        // Both sides, as the upload does: addImage() alone saves an image without task
        $image->setTask($task);
        $task->addImage($image);
        $this->entityManager->persist($image);
        $this->entityManager->flush();
    }

    /**
     * Handed to another coop, which accepted it
     */
    private function subcontract(Delivery $delivery): Subcontract
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $subcontractor = (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.test')
            ->setClientId('client')
            ->setClientSecret('s3cr3t')
            ->setSharePercent(80)
            ->setEnabled(true);
        $entityManager->persist($subcontractor);

        $subcontract = Subcontract::create(
            $subcontractor,
            $delivery,
            array_values($delivery->getTasks()),
            800,
            ['a.coopcycle.test'],
            new \DateTimeImmutable('+1 hour'),
        );
        $subcontract->received(63);
        $subcontract->accept(new \DateTimeImmutable());
        $entityManager->persist($subcontract);
        $entityManager->flush();

        return $subcontract;
    }

    /**
     * As saving the form does, and forgets the calls made until then
     */
    private function retryAfterFailedPickup(Delivery $delivery): Delivery
    {
        $container = static::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $retrier = $container->get(DeliveryRetrier::class);

        $this->applySubcontractEvent($this->subcontract($delivery), 'task.failed', $delivery->getPickup(), ['failureReasonCode' => 'WEATHER']);
        $this->bol->forget();

        $retry = $retrier->createDraft($delivery, new \DateTimeImmutable());
        $retrier->takeOver($delivery, $retry);
        $entityManager->persist($retry);
        $entityManager->flush();
        $container->get(DeliveryOrderManager::class)->createOrder($retry);
        $entityManager->flush();
        $retrier->close($delivery, $retry);

        return $retry;
    }

    private function findSubcontract(Subcontract $subcontract): Subcontract
    {
        return static::getContainer()->get(EntityManagerInterface::class)->find(Subcontract::class, $subcontract->getId());
    }

    private function applySubcontractEvent(Subcontract $subcontract, string $type, Task $task, array $data = []): void
    {
        $container = static::getContainer();

        $container->get(SubcontractEventApplier::class)->apply(new SubcontractEvent(
            Uuid::uuid4()->toString(),
            $subcontract,
            $type,
            new \DateTime(),
            ['ref' => $container->get(RequestPayloadBuilder::class)->getRef($task)] + $data,
        ));
        $container->get(EntityManagerInterface::class)->flush();
    }

    /**
     * Fetched again: each webhook request resets the entity manager.
     */
    private function findDelivery(): ?Delivery
    {
        /** @var DeliveryRepository $repository */
        $repository = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Delivery::class);

        return $repository->findByLoUri($this->loUri);
    }

    private function sendServiceRequestEvent(string $triggerType, int $revision, string $requestStatus, bool $twice = false): array
    {
        $serviceRequest = json_decode((string) file_get_contents(__DIR__.'/../../Resources/rdc/'.$this->serviceRequestFixture()), true);
        $serviceRequest['id'] = basename($this->loUri);
        $serviceRequest['requestStatus'] = $requestStatus;

        $event = [
            'notificationMetadata' => [
                'notificationType' => 'UPDATES',
                'resourceType' => 'ServiceRequest',
                'loUri' => $this->loUri,
                'loMemberIdentifier' => self::CONNECTION,
                'loRevision' => $revision,
                'triggerType' => $triggerType,
                'triggerMemberIdentifier' => self::CONNECTION,
                'triggerDate' => (new \DateTimeImmutable())->format(\DateTimeInterface::RFC3339_EXTENDED),
            ],
            'lo' => $serviceRequest,
        ];

        $this->client->request('POST', '/api/v1/webhooks/rdc', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SECRET' => self::SECRET,
            'HTTP_X_WEBHOOK_SOURCE' => self::CONNECTION,
        ], content: (string) json_encode($twice ? [$event, $event] : [$event]));

        $this->assertResponseStatusCodeSame(202);

        return json_decode((string) $this->client->getResponse()->getContent(), true)['results'];
    }

    /**
     * Our node with our login, the requestor's node with our login in its
     * realm: both as our member.
     */
    private function assertCallsUseTheLoginOfTheirNode(): void
    {
        foreach ($this->bol->calls() as $call) {
            $token = str_starts_with($call['url'], self::OUR_NODE) ? 'token-COOPCYCLE' : 'token-REQUESTOR';

            $this->assertSame([sprintf('Authorization: Bearer %s', $token)], $call['headers']['authorization'], $call['url']);
            $this->assertSame([sprintf('X-BOL-Member-Identifier: %s', self::OUR_MEMBER)], $call['headers']['x-bol-member-identifier'], $call['url']);
        }
    }

    private function loPath(): string
    {
        return (string) parse_url($this->loUri, PHP_URL_PATH);
    }

    private function taskManager(): TaskManager
    {
        return static::getContainer()->get(TaskManager::class);
    }

    private function operationsByPath(array $changeRequest): array
    {
        return array_column($changeRequest['operations'], 'value', 'path');
    }

    private function setEnv(string $name, string $value): void
    {
        $this->previousEnv[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null];
        $_SERVER[$name] = $_ENV[$name] = $value;
    }

    private function restoreEnv(string $name, mixed $server, mixed $env): void
    {
        if (is_null($server)) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = $server;
        }

        if (is_null($env)) {
            unset($_ENV[$name]);
        } else {
            $_ENV[$name] = $env;
        }
    }
}
