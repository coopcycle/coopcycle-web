<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler;

use AppBundle\Entity\Address;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Integration\Rdc\Api\RdcClientFactory;
use AppBundle\Integration\Rdc\Api\RdcException;
use AppBundle\Integration\Rdc\Enum\ResponseStatus;
use AppBundle\Message\RdcDropoffStatusUpdateMessage;
use AppBundle\Message\RdcPickupStatusUpdateMessage;
use AppBundle\Integration\Rdc\Api\RdcClientInterface;
use AppBundle\Integration\Rdc\Enum\ActionState;
use AppBundle\Integration\Rdc\Enum\EventCode;
use AppBundle\Integration\Rdc\Enum\EventDomain;
use AppBundle\Integration\Rdc\Enum\EventType;
use AppBundle\Integration\Rdc\Enum\ExecutionStatus;
use AppBundle\Integration\Rdc\Enum\ServiceStatus;
use AppBundle\Integration\Rdc\RdcServiceIds;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

trait RdcStatusUpdateHandlerTrait
{
    public function getRdcClient(Task $task): ?RdcClientInterface
    {
        $delivery = $task->getDelivery();
        if (is_null($delivery)) {
            return null;
        }

        $store = $delivery->getStore();
        if (is_null($store)) {
            return null;
        }

        $rdcConnectionId = $store->getRdcConnectionId();
        if (is_null($rdcConnectionId)) {
            return null;
        }

        return $this->rdcClientFactory->create($rdcConnectionId);
    }

    public function processStatusUpdate(RdcPickupStatusUpdateMessage|RdcDropoffStatusUpdateMessage $message, array $config): void
    {
        if (!$this->rdcEnabled) {
            return;
        }

        $task = $this->entityManager->find(Task::class, $message->taskId);
        if (is_null($task)) {
            return;
        }

        $rdcClient = $this->getRdcClient($task);
        if (is_null($rdcClient)) {
            $this->logger->warning('No RDC client available', [
                'task_id' => $message->taskId,
            ]);
            return;
        }

        $delivery = $task->getDelivery();

        // The delivery that does it again took over its service
        if (Task::STATUS_CANCELLED === $message->coopcycleStatus && !is_null(DeliveryRetrier::getRetryId($delivery))) {
            $this->logger->info('Skipping RDC status update: the delivery is done again', [
                'task_id' => $message->taskId,
                'delivery_id' => $delivery->getId(),
            ]);

            return;
        }

        $serviceId = RdcServiceIds::getServiceId($delivery);
        $actionTime = $message->actionTime ?? new \DateTimeImmutable();

        $activityId = RdcServiceIds::getActivityId($delivery);

        $address = $task->getAddress();
        $location = $this->buildLocationUpdate($address, $config['actionType'], $actionTime, $task);

        match ([$message->coopcycleStatus, $task->getType()]) {
            [Task::STATUS_DONE, Task::TYPE_PICKUP] => $this->handleStatusDoing($rdcClient, $serviceId, $activityId, $location, $actionTime, $config, $task),
            [Task::STATUS_DONE, Task::TYPE_DROPOFF] => $this->handleStatusDone($rdcClient, $serviceId, $activityId, $location, $actionTime, $config, $task),
            [Task::STATUS_CANCELLED, Task::TYPE_PICKUP],
            [Task::STATUS_CANCELLED, Task::TYPE_DROPOFF] => $this->handleStatusCancelled($rdcClient, $serviceId, $activityId, $task),
            default => null
        };

        $this->logger->info('Processed RDC status update', [
            'task_id' => $message->taskId,
            'service_id' => $serviceId,
            'status' => $message->coopcycleStatus,
        ]);
    }

    private function handleStatusDoing(
        RdcClientInterface $rdcClient,
        string $serviceId,
        string $activityId,
        array $location,
        \DateTimeImmutable $actionTime,
        array $config,
        Task $task
    ): void {
        $this->patchExecution($rdcClient, 'services', $serviceId, ExecutionStatus::STARTED->value, $location, false);
        $this->patchExecution($rdcClient, 'activities', $activityId, ExecutionStatus::STARTED->value, $location, false);

        $this->postEvents($rdcClient, 'services', $serviceId, $config['startServiceEvents'] ?? [], $location, $actionTime, $task);
        $this->postEvents($rdcClient, 'activities', $activityId, $config['startActivityEvents'] ?? [], $location, $actionTime, $task);
    }

    private function handleStatusDone(
        RdcClientInterface $rdcClient,
        string $serviceId,
        string $activityId,
        array $location,
        \DateTimeImmutable $actionTime,
        array $config,
        Task $task
    ): void {
        $documents = $this->buildDocumentsFromTask($task);
        $this->patchExecution($rdcClient, 'services', $serviceId, ExecutionStatus::FINISHED->value, $location, true, $documents);
        $this->patchExecution($rdcClient, 'activities', $activityId, ExecutionStatus::FINISHED->value, $location, true);

        $this->postEvents($rdcClient, 'services', $serviceId, $config['serviceEvents'] ?? [], $location, $actionTime, $task);
        $this->postEvents($rdcClient, 'activities', $activityId, $config['activityEvents'] ?? [], $location, $actionTime, $task);
    }

    private function handleStatusCancelled(
        RdcClientInterface $rdcClient,
        string $serviceId,
        string $activityId,
        Task $task
    ): void {
        // Nothing happened on the spot: only the status changes, without a
        // location or its timestamps
        $cancelled = ['executionStatus' => ExecutionStatus::CANCELLED->value];
        $this->sendPatch($rdcClient, 'services', $serviceId, $cancelled);
        $this->sendPatch($rdcClient, 'activities', $activityId, $cancelled);
        $this->notifyRemoteCancellation($rdcClient, $task);
    }

    private function notifyRemoteCancellation(RdcClientInterface $rdcClient, Task $task): void
    {
        $pickup = $this->extractPickup($task);
        if (is_null($pickup)) {
            return;
        }

        $loUri = $this->extractLoUri($pickup);
        if (is_null($loUri)) {
            $this->logger->warning('No rdc.lo_uri found in delivery metadata', [
                'delivery_id' => $task->getDelivery()?->getId(),
            ]);
            return;
        }

        // The requestor cancelled it on its node: nothing to send back
        if ($task->getDelivery()?->getMetadata()['rdc']['cancelled_by_requestor'] ?? false) {
            $this->logger->info('Delivery cancelled by its requestor, its service request is left as is', [
                'lo_uri' => $loUri,
            ]);
            return;
        }

        $loRevision = $this->fetchLoRevision($rdcClient, $loUri);
        if (is_null($loRevision)) {
            return;
        }

        $changeRequest = $this->buildCancellationChangeRequest(
            $loRevision,
            $rdcClient->getMemberIdentifier(),
            sprintf('Service livraison %s annulé', $task->getDelivery()->getId())
        );
        $this->postCancellationChangeRequest($rdcClient, $loUri, $changeRequest);
    }

    private function extractPickup(Task $task): ?Task
    {
        $delivery = $task->getDelivery();
        if (is_null($delivery)) {
            return null;
        }

        return $delivery->getPickup();
    }

    private function extractLoUri(Task $pickup): ?string
    {
        $delivery = $pickup->getDelivery();
        if (is_null($delivery)) {
            return null;
        }

        $metadata = $delivery->getMetadata();

        return $metadata['rdc']['lo_uri'] ?? null;
    }

    private function fetchLoRevision(RdcClientInterface $rdcClient, string $loUri): ?string
    {
        try {
            $response = $rdcClient->getRemote($loUri);

            // A refused read (e.g. a 403 when the ACL doesn't cover us) must
            // fail the message like the change-request does, so that it's
            // retried instead of skipping the cancellation.
            $statusCode = $response->getStatusCode();
            if ($statusCode >= 400) {
                throw new \RuntimeException(sprintf('Remote revision read failed: HTTP %d', $statusCode));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Failed to fetch remote revision', [
                'lo_uri' => $loUri,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        $loRevision = $response->getHeaders(false)['x-revision'][0] ?? null;

        if (is_null($loRevision)) {
            $this->logger->warning('No revision found in remote response', [
                'lo_uri' => $loUri,
            ]);
        }

        return $loRevision;
    }

    private function buildCancellationChangeRequest(string $loRevision, string $memberIdentifier, string $description): array
    {
        return [
            'logisticsObjectRevision' => $loRevision,
            'description' => $description,
            'operations' => [
                [
                    'op' => 'add',
                    'path' => '/responseStatus',
                    'value' => ResponseStatus::CANCELLED->value,
                ],
            ],
            'requestorMemberIdentifier' => $memberIdentifier,
        ];
    }

    private function postCancellationChangeRequest(
        RdcClientInterface $rdcClient,
        string $loUri,
        array $changeRequest
    ): void {
        $remoteChangeRequestUrl = sprintf('%s/change-requests?source=true', $loUri);

        try {
            $response = $rdcClient->postRemote($remoteChangeRequestUrl, $changeRequest);

            $statusCode = $response->getStatusCode();
            if ($statusCode >= 400) {
                $this->logger->error('Remote cancellation failed', [
                    'lo_uri' => $loUri,
                    'status' => $statusCode,
                ]);
                throw new \RuntimeException(sprintf('Remote cancellation failed: HTTP %d', $statusCode));
            }

            $this->logger->info('Remote cancellation notified successfully', [
                'lo_uri' => $loUri,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to post cancellation change request', [
                'lo_uri' => $loUri,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function patchExecution(
        RdcClientInterface $rdcClient,
        string $resourceType,
        string $resourceId,
        string $executionStatus,
        array $location,
        bool $isEndLocation = false,
        array $documents = []
    ): void {
        $payload = $isEndLocation
            ? ['executionStatus' => $executionStatus, 'endLocation' => $location]
            : ['executionStatus' => $executionStatus, 'startLocation' => $location];

        if (!empty($documents)) {
            $payload['documents'] = $documents;
        }

        $this->sendPatch($rdcClient, $resourceType, $resourceId, $payload);
    }

    private function sendPatch(RdcClientInterface $rdcClient, string $resourceType, string $resourceId, array $payload): void
    {
        // A refused update (the BOL down, a bad payload) must fail the message,
        // or Messenger considers it delivered and it's lost
        $path = sprintf('/%s/%s', $resourceType, $resourceId);
        $response = $rdcClient->patch($path, $payload);
        if ($response->getStatusCode() >= 400) {
            throw RdcException::refused(sprintf('PATCH %s', $path), $response);
        }
    }

    private function postEvents(
        RdcClientInterface $rdcClient,
        string $resourceType,
        string $resourceId,
        array $events,
        array $location,
        \DateTimeImmutable $actionTime,
        Task $task
    ): void {
        $documents = $this->buildDocumentsFromTask($task);
        foreach ($events as $event) {
            $this->postExecutionEvent(
                $rdcClient,
                $resourceType,
                $resourceId,
                $event['code'],
                $event['type'],
                $location,
                sprintf($event['description'], $resourceId),
                $actionTime,
                $documents
            );
        }
    }

    private function postExecutionEvent(
        RdcClientInterface $rdcClient,
        string $resourceType,
        string $resourceId,
        EventCode $code,
        EventType $eventType,
        array $location,
        string $description,
        \DateTimeImmutable $actionTime,
        array $documents = []
    ): void {
        $payload = [
            'eventType' => $eventType->value,
            'code' => $code->value,
            'domain' => EventDomain::BUSINESS->value,
            'description' => $description,
            'location' => $location,
            'actualDateTime' => $actionTime->format(\DateTimeInterface::ATOM),
            'creationDateTime' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        $this->eventDispatcher->dispatch($rdcClient, $resourceType, $resourceId, $payload, $documents);
    }

    private function buildDocumentsFromTask(Task $task): array
    {
        $documents = [];
        $subtype = $task->isPickup() ? 'DELIVERY_ADDITIONAL_EVIDENCE' : 'PROOF_OF_DELIVERY';
        foreach ($task->getImages() as $image) {
            $documents[] = $this->buildDocumentFromImage($image, $subtype);
        }
        return $documents;
    }

    private function buildDocumentFromImage(TaskImage $image, string $subtype): array
    {
        return [
            'cmsUri' => $this->urlGenerator->generate(
                'task_image_public',
                ['path' => $image->getImageName()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
            'documentName' => 'Photo de preuve de livraison',
            'documentType' => 'TRANSPORT',
            'documentSubtype' => $subtype,
        ];
    }

    private function buildLocationUpdate(Address $address, string $actionType, \DateTimeImmutable $actionTime, ?Task $task = null): array
    {
        $isDropoff = !is_null($task) && $task->getType() === Task::TYPE_DROPOFF;

        return [
            'address' => [
                'addressCountry' => ['countryCode' => 'FR', 'countryName' => 'France'],
                'addressLocality' => $address->getAddressLocality(),
                'postalCode' => $address->getPostalCode(),
                'addressLines' => [$address->getStreetAddress()],
            ],
            'locationName' => '',
            'actualStartDateTime' => $actionTime->format(\DateTimeInterface::ATOM),
            'actualEndDateTime' => $isDropoff
                ? $actionTime->modify('+5 minutes')->format(\DateTimeInterface::ATOM)
                : $actionTime->format(\DateTimeInterface::ATOM),
            'action' => [
                'actionName' => $isDropoff ? 'Déchargement' : 'Chargement',
                'actionState' => ActionState::ACTUAL->value,
                'actionType' => 'HANDLING',
                'actionSubtype' => $actionType,
                'sequenceNumber' => 1,
            ],
        ];
    }
}
