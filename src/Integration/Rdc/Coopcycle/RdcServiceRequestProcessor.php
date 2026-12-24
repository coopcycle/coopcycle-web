<?php

declare(strict_types=1);

namespace AppBundle\Integration\Rdc\Coopcycle;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Address;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\DeliveryRepository;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Store;
use AppBundle\Entity\Sylius\CalculateUsingPricingRules;
use AppBundle\Integration\Rdc\Api\RdcServiceFacade;
use AppBundle\Integration\Rdc\DTO\RdcApiServiceRequest;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\ZoneResolver;
use AppBundle\Utils\AreaFilter;
use AppBundle\Utils\AreaFilterTarget;
use AppBundle\Utils\PostalCodeFilter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class RdcServiceRequestProcessor
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DeliveryOrderManager $deliveryOrderManager,
        private readonly RdcServiceFacade $serviceFacade,
        private readonly RdcServiceRequestMapper $mapper,
        private readonly ZoneResolver $zoneResolver,
        private readonly LoggerInterface $logger,
        private readonly CreateIncident $createIncident,
        private readonly TranslatorInterface $translator,
        private readonly array $rdcConnections = [],
    ) {}

    /**
     * @return Delivery|null null when the service request is outside the area of the connection
     */
    public function process(RdcApiServiceRequest $apiRequest, Store $store, ?string $originNodeUri = null, ?int $loRevision = null): ?Delivery
    {
        // The BOL service is done for the requestor: without one, fail before
        // creating a delivery that could never be answered.
        if (is_null($apiRequest->getRequestorName())) {
            throw new \InvalidArgumentException('The service request has no requestor');
        }

        // The BOL calls must go through the connection the service request came
        // from, which is also the one status updates use (see RdcTaskContextResolver).
        $connectionId = $store->getRdcConnectionId();
        if (empty($connectionId)) {
            throw new \InvalidArgumentException(sprintf('Store "%s" has no RDC connection', $store->getId()));
        }

        // When a BOL call failed, Messenger retries the whole message: reuse the
        // delivery saved by the previous attempt instead of creating another one.
        $delivery = $this->findDelivery($originNodeUri ?? $apiRequest->getUri());
        if (is_null($delivery)) {
            // Mapping geocodes the addresses, which the area filter needs
            $delivery = $this->mapper->mapToDelivery($apiRequest, $store, $originNodeUri);
            if (!$this->isInArea($delivery, $connectionId, $originNodeUri ?? $apiRequest->getUri())) {
                return null;
            }

            $this->createDelivery($delivery, $apiRequest);
        } else {
            $this->logger->info('Resuming RDC delivery from a previous attempt', [
                'delivery_id' => $delivery->getId(),
                'lo_uri' => $apiRequest->getUri(),
            ]);
        }

        $serviceFacade = $this->serviceFacade->forConnection($connectionId);

        try {
            $pickupAddress = $this->mapper->mapPickupAddress($apiRequest);
            $dropoffAddress = $this->mapper->mapDropoffAddress($apiRequest);
            $pickupTimeSlot = $this->mapper->mapTimeSlot($apiRequest->getPickupTimeSlot());
            $dropoffTimeSlot = $this->mapper->mapTimeSlot($apiRequest->getDropoffTimeSlot());

            // Service and activity ids are deterministic, so creating them twice
            // would conflict: remember each one as soon as it exists.
            $serviceId = $delivery->getMetadata()['rdc']['service_id'] ?? null;
            if (is_null($serviceId)) {
                $serviceId = $serviceFacade->createService(
                    (string) $delivery->getId(),
                    $apiRequest,
                    $apiRequest->getBarcode(),
                    $apiRequest->getContractRef(),
                    $originNodeUri,
                    $pickupAddress,
                    $dropoffAddress,
                    $pickupTimeSlot,
                    $dropoffTimeSlot
                );
                $delivery->setMetadata('rdc.service_id', $serviceId);
                $this->entityManager->flush();
            }

            $activityId = $delivery->getMetadata()['rdc']['activity_id'] ?? null;
            if (is_null($activityId)) {
                $pickupTaskId = (string) $delivery->getPickup()->getId();
                $serviceUri = sprintf('%s/services/%s', $serviceFacade->getRdcClient()->getBaseUrl(), $serviceId);
                $activityId = $serviceFacade->createActivity(
                    $pickupTaskId,
                    $serviceUri,
                    $pickupAddress,
                    $dropoffAddress,
                    $pickupTimeSlot,
                    $dropoffTimeSlot
                );
                $delivery->setMetadata('rdc.activity_id', $activityId);
                $this->entityManager->flush();
            }

            $serviceFacade->linkActivityToService($serviceId, $activityId);

            $this->logger->info('BOL Service and Activity created', [
                'delivery_id' => $delivery->getId(),
                'service_id' => $serviceId,
                'activity_id' => $activityId,
            ]);

            $serviceFacade->notifyOriginNode(
                $originNodeUri ?? $apiRequest->getUri(),
                $serviceId,
                $apiRequest,
                $loRevision
            );

        } catch (\Throwable $e) {
            $this->logger->error('BOL operations failed after delivery save', [
                'delivery_id' => $delivery->getId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        return $delivery;
    }

    private function findDelivery(?string $loUri): ?Delivery
    {
        if (empty($loUri)) {
            return null;
        }

        /** @var DeliveryRepository $repository */
        $repository = $this->entityManager->getRepository(Delivery::class);

        return $repository->findByLoUri($loUri);
    }

    private function createDelivery(Delivery $delivery, RdcApiServiceRequest $apiRequest): void
    {
        $this->entityManager->persist($delivery);

        // Saved with the delivery: automatic sending to a subcontractor starts
        // as soon as it is, and an address to review prevents it
        $addressReviews = $this->addressReviews($delivery);
        foreach ($addressReviews as $incident) {
            $this->entityManager->persist($incident);
        }

        $this->deliveryOrderManager->createOrder($delivery, [
            'pricingStrategy' => new CalculateUsingPricingRules(),
            'persist' => true,
        ]);
        $this->entityManager->flush();

        $this->logger->info('Delivery and order created', [
            'delivery_id' => $delivery->getId(),
            'order_number' => $delivery->getOrder()?->getNumber(),
            'lo_uri' => $apiRequest->getUri(),
        ]);

        foreach ($addressReviews as $incident) {
            ($this->createIncident)($incident, null);
        }
        $this->entityManager->flush();
    }

    /**
     * @return Incident[]
     */
    private function addressReviews(Delivery $delivery): array
    {
        $incidents = [];
        foreach ($delivery->getTasks() as $task) {
            $address = $task->getAddress();
            if (is_null($address) || !$this->mapper->isNotFound($address)) {
                continue;
            }

            $parameters = ['%address%' => $address->getStreetAddress()];

            $incident = new Incident();
            $incident->setTask($task);
            $incident->setFailureReasonCode(Incident::ADDRESS_REVIEW_NEEDED);
            $incident->setPriority(Incident::PRIORITY_HIGH);
            $incident->setTitle($this->translator->trans('rdc.incident.address_review', $parameters));
            $incident->setDescription($this->translator->trans('rdc.incident.address_not_found', $parameters));
            // Read by the form that fixes the address, as for the EDI imports
            $incident->setMetadata([['transporter_address' => $address->getStreetAddress()]]);

            $incidents[] = $incident;
        }

        return $incidents;
    }

    // Several instances can receive the same service requests, each one only
    // keeps those of its area (zones and/or postal codes, see AreaFilter). A
    // filtered out request is left unanswered, for the instance it belongs to.
    private function isInArea(Delivery $delivery, string $connectionId, ?string $loUri): bool
    {
        $config = $this->rdcConnections[$connectionId] ?? [];
        $context = [
            'lo_uri' => $loUri,
            'rdc_connection_id' => $connectionId,
        ];

        $postalCodeFilter = new PostalCodeFilter($config['postalCodes'] ?? []);
        $zoneIris = $config['zones'] ?? [];
        if (empty($zoneIris) && !$postalCodeFilter->isEnabled()) {
            return true;
        }

        // A misconfigured filter keeps nothing: keeping everything would make
        // every instance answer the same service requests
        $filterOn = $config['filterOn'] ?? AreaFilterTarget::Any->value;
        $target = is_string($filterOn) ? AreaFilterTarget::tryFrom($filterOn) : null;
        if (is_null($target)) {
            $this->logger->error(
                sprintf(
                    'RDC filterOn "%s" is not one of "pickup", "dropoff", "any", "all": every service request is filtered out',
                    is_string($filterOn) ? $filterOn : get_debug_type($filterOn)
                ),
                $context
            );

            return false;
        }

        $zones = $this->zoneResolver->resolve($zoneIris, $this->logger, $context);
        if (empty($zones) && !$postalCodeFilter->isEnabled()) {
            $this->logger->error(
                'None of the RDC zones exists and there are no postal codes to fall back on: every service request is filtered out',
                $context + ['zones' => $zoneIris]
            );

            return false;
        }

        $pickup = $this->withKnownPosition($delivery->getPickup()->getAddress());
        $dropoff = $this->withKnownPosition($delivery->getDropoff()->getAddress());

        $keeps = (new AreaFilter($postalCodeFilter, $zones, $target))->keeps($pickup, $dropoff);

        $details = $context + [
            'filter_on' => $target->value,
            'zones' => array_map(fn(mixed $iri) => is_string($iri) ? $iri : get_debug_type($iri), $zoneIris),
            'postal_codes' => $postalCodeFilter->getPrefixes(),
            // The geocoded one when the request has none (see RdcServiceRequestMapper)
            'pickup_postal_code' => $pickup?->getPostalCode(),
            'dropoff_postal_code' => $dropoff?->getPostalCode(),
        ];

        // Neither coordinates nor postal code to check: keep it, the dispatcher reviews it
        if (is_null($keeps)) {
            $this->logger->warning('RDC service request kept without knowing whether it is in the area', $details);

            return true;
        }

        if (!$keeps) {
            $this->logger->info('RDC service request filtered out by area', $details);
        }

        return $keeps;
    }

    // The placeholder coordinates of an address that wasn't found would put it
    // in the zones of every instance: only its postal code counts
    private function withKnownPosition(?Address $address): ?Address
    {
        if (is_null($address) || !$this->mapper->isNotFound($address)) {
            return $address;
        }

        $withoutPosition = new Address();
        $withoutPosition->setPostalCode($address->getPostalCode());

        return $withoutPosition;
    }
}
