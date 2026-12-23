<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use AppBundle\Api\Dto\RejectSubcontractRequestInput;
use AppBundle\Api\Dto\ReleaseSubcontractRequestInput;
use AppBundle\Api\Dto\SubcontractRequestInput;
use AppBundle\Api\State\AcceptSubcontractRequestProcessor;
use AppBundle\Api\State\CancelSubcontractRequestProcessor;
use AppBundle\Api\State\PendingSubcontractRequestsProvider;
use AppBundle\Api\State\RejectSubcontractRequestProcessor;
use AppBundle\Api\State\ReleaseSubcontractRequestProcessor;
use AppBundle\Api\State\SubcontractRequestProcessor;
use AppBundle\Api\State\WithdrawSubcontractRequestProcessor;
use AppBundle\Domain\Task\Event\TaskDone;
use AppBundle\Domain\Task\Event\TaskFailed;
use AppBundle\Domain\Task\Event\TaskStarted;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskEvent;
use AppBundle\Enum\SubcontractRequestState;
use Gedmo\Timestampable\Traits\Timestampable;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Annotation\SerializedName;

/**
 * A delivery a contractor coop asks us to do, as we received it.
 *
 * There is no delivery until the request is accepted: pending requests stay
 * off the dispatch board, the stats and the invoicing export. Accepting it
 * creates a normal delivery for the contractor's store.
 *
 * @see docs/subcontracting.md
 */
#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/subcontracting/requests',
            input: SubcontractRequestInput::class,
            processor: SubcontractRequestProcessor::class,
            security: "is_granted('ROLE_OAUTH2_SUBCONTRACTING')",
            openapiContext: ['summary' => 'Receives a delivery from a contractor coop. Idempotent on remoteId.'],
        ),
        new Get(
            uriTemplate: '/subcontracting/requests/{id}',
            security: "is_granted('ROLE_OAUTH2_SUBCONTRACTING') and is_granted('view', object)",
        ),
        new Post(
            uriTemplate: '/subcontracting/requests/{id}/withdraw',
            input: false,
            deserialize: false,
            status: 200,
            processor: WithdrawSubcontractRequestProcessor::class,
            security: "is_granted('ROLE_OAUTH2_SUBCONTRACTING')",
            openapiContext: ['summary' => 'Withdraws a request that is still pending. 409 once accepted.'],
        ),
        new Post(
            uriTemplate: '/subcontracting/requests/{id}/cancel',
            input: false,
            deserialize: false,
            status: 200,
            processor: CancelSubcontractRequestProcessor::class,
            security: "is_granted('ROLE_OAUTH2_SUBCONTRACTING')",
            openapiContext: ['summary' => 'Cancels an accepted request before pickup. 409 once picked up.'],
        ),
        new GetCollection(
            uriTemplate: '/subcontracting/requests',
            paginationEnabled: false,
            provider: PendingSubcontractRequestsProvider::class,
            security: "is_granted('ROLE_DISPATCHER')",
            normalizationContext: ['groups' => ['subcontract_request', 'subcontract_request_inbox']],
            openapiContext: ['summary' => 'The requests waiting for a dispatcher, soonest to expire first.'],
        ),
        new Post(
            uriTemplate: '/subcontracting/requests/{id}/accept',
            input: false,
            deserialize: false,
            status: 200,
            processor: AcceptSubcontractRequestProcessor::class,
            security: "is_granted('ROLE_DISPATCHER')",
            openapiContext: ['summary' => 'Accepts a pending request and creates its delivery.'],
        ),
        new Post(
            uriTemplate: '/subcontracting/requests/{id}/reject',
            input: RejectSubcontractRequestInput::class,
            status: 200,
            processor: RejectSubcontractRequestProcessor::class,
            security: "is_granted('ROLE_DISPATCHER')",
            openapiContext: ['summary' => 'Rejects a pending request, with a reason sent to the contractor.'],
        ),
        new Post(
            uriTemplate: '/subcontracting/requests/release',
            input: ReleaseSubcontractRequestInput::class,
            status: 200,
            processor: ReleaseSubcontractRequestProcessor::class,
            security: "is_granted('ROLE_DISPATCHER')",
            denormalizationContext: ['groups' => ['subcontract_request_release']],
            openapiContext: ['summary' => 'Gives the delivery of a task back to its contractor before pickup, with a reason.'],
        ),
    ],
    normalizationContext: ['groups' => ['subcontract_request']],
)]
class SubcontractRequest
{
    use Timestampable;

    public const REJECTION_DISABLED = 'disabled';
    public const REJECTION_LOOP = 'loop';
    public const REJECTION_CURRENCY_MISMATCH = 'currency_mismatch';
    public const REJECTION_EXPIRED = 'expired';
    public const REJECTION_CLOSED = 'closed';

    public const TASK_REF_METADATA = 'subcontract_ref';

    /**
     * The labels on the contractor's parcels: its own and its carrier's.
     * Our couriers scan them, see TaskRepository::findByBarcode().
     */
    public const TASK_BARCODES_METADATA = 'contractor_barcodes';

    /**
     * The contractor's order number, on the delivery: its reference on our invoices.
     */
    public const DELIVERY_ORDER_NUMBER_METADATA = 'contractor_order_number';

    #[Groups(['subcontract_request'])]
    private ?int $id = null;

    private ?Contractor $contractor = null;

    /**
     * The id of the contractor's subcontract: our idempotency key.
     */
    #[Groups(['subcontract_request'])]
    private string $remoteId = '';

    #[Groups(['subcontract_request'])]
    private SubcontractRequestState $state = SubcontractRequestState::PENDING;

    /**
     * What the contractor sent, as received.
     */
    private array $payload = [];

    /**
     * In cents, before tax. Null when we price the delivery ourselves.
     */
    #[Groups(['subcontract_request_inbox'])]
    private ?int $price = null;

    /**
     * Hosts of the instances the request already went through, the contractor included.
     *
     * @var string[]
     */
    private array $chain = [];

    private ?\DateTimeInterface $expiresAt = null;

    private ?Delivery $delivery = null;

    #[Groups(['subcontract_request'])]
    private ?string $rejectionReason = null;

    /**
     * @param string[] $chain
     */
    public static function create(
        Contractor $contractor,
        string $remoteId,
        array $payload,
        ?int $price,
        array $chain,
        \DateTimeInterface $expiresAt,
    ): self {
        $request = new self();
        $request->contractor = $contractor;
        $request->remoteId = $remoteId;
        $request->payload = $payload;
        $request->price = $price;
        $request->chain = $chain;
        $request->expiresAt = $expiresAt;

        return $request;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContractor(): ?Contractor
    {
        return $this->contractor;
    }

    public function getRemoteId(): string
    {
        return $this->remoteId;
    }

    public function getState(): SubcontractRequestState
    {
        return $this->state;
    }

    public function isPending(): bool
    {
        return SubcontractRequestState::PENDING === $this->state;
    }

    public function isAccepted(): bool
    {
        return SubcontractRequestState::ACCEPTED === $this->state;
    }

    /**
     * Once one of our couriers has picked a delivery up, it can no longer be
     * cancelled nor given back.
     */
    public function isPickedUp(): bool
    {
        if (is_null($this->delivery)) {
            return false;
        }

        $pickedUp = array_filter($this->delivery->getTasks(), fn(Task $task) => $task->isPickup() && $task->isDone());

        return !empty($pickedUp);
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * The tasks as the contractor sent them.
     */
    public function getPayloadTasks(): array
    {
        return $this->payload['tasks'] ?? [];
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    /**
     * @return string[]
     */
    public function getChain(): array
    {
        return $this->chain;
    }

    #[Groups(['subcontract_request_inbox'])]
    public function getExpiresAt(): ?\DateTimeInterface
    {
        return $this->expiresAt;
    }

    public function isExpired(\DateTimeInterface $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function getDelivery(): ?Delivery
    {
        return $this->delivery;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function accept(Delivery $delivery): void
    {
        $this->assertPending();

        $this->delivery = $delivery;
        $this->state = SubcontractRequestState::ACCEPTED;
    }

    public function reject(string $reason): void
    {
        $this->assertPending();

        $this->rejectionReason = $reason;
        $this->state = SubcontractRequestState::REJECTED;
    }

    public function expire(): void
    {
        $this->assertPending();

        $this->state = SubcontractRequestState::EXPIRED;
    }

    public function withdraw(): void
    {
        $this->assertPending();

        $this->state = SubcontractRequestState::WITHDRAWN;
    }

    /**
     * The contractor cancelled the delivery before pickup.
     */
    public function cancel(): void
    {
        $this->assertAcceptedAndNotPickedUp();

        $this->state = SubcontractRequestState::CANCELLED;
    }

    /**
     * One of our dispatchers gave the delivery back to the contractor before
     * pickup. The reason is sent to the contractor.
     */
    public function release(string $reason): void
    {
        $this->assertAcceptedAndNotPickedUp();

        $this->rejectionReason = $reason;
        $this->state = SubcontractRequestState::RELEASED;
    }

    /**
     * The name of the store we created for the contractor, as dispatchers know it.
     */
    #[Groups(['subcontract_request_inbox'])]
    public function getContractorName(): string
    {
        return $this->contractor?->getStore()?->getName() ?? '';
    }

    /**
     * What dispatchers need to decide, before any task exists.
     *
     * @return array<int,array{type:string,streetAddress:string,after:?string,before:string,comments:?string}>
     */
    #[Groups(['subcontract_request_inbox'])]
    public function getRequestedTasks(): array
    {
        return array_map(fn(array $task) => [
            'type' => $task['type'],
            'streetAddress' => $task['address']['streetAddress'],
            'after' => $task['after'] ?? null,
            'before' => $task['before'],
            'comments' => $task['comments'] ?? null,
        ], $this->getPayloadTasks());
    }

    /**
     * Who our courier says signed: the contact name, when it is no longer the
     * one the contractor sent. Null otherwise, the contractor knows that one.
     */
    public function getSignatory(Task $task): ?string
    {
        $ref = $task->getMetadata()[self::TASK_REF_METADATA] ?? '';
        $sent = null;
        foreach ($this->getPayloadTasks() as $payloadTask) {
            if (($payloadTask['ref'] ?? null) === $ref) {
                $sent = $payloadTask['address']['contactName'] ?? null;
            }
        }

        $contactName = $task->getAddress()?->getContactName();

        return empty($contactName) || $contactName === $sent ? null : $contactName;
    }

    /**
     * Where each task we created stands, by the contractor's reference, so the
     * contractor can catch up on events it missed. The links to the images are
     * added by SubcontractRequestNormalizer.
     *
     * What is not known is left out.
     *
     * @return array<int,array{ref:string,status:string,at?:string,notes?:string,failureReasonCode?:string,contactName?:string}>
     */
    #[Groups(['subcontract_request'])]
    #[SerializedName('tasks')]
    public function getTaskStatuses(): array
    {
        if (is_null($this->delivery)) {
            return [];
        }

        return array_values(array_map(function (Task $task): array {
            $event = $this->getStatusEvent($task);

            return [
                'ref' => $task->getMetadata()[self::TASK_REF_METADATA] ?? '',
                'status' => $task->getStatus(),
            ] + array_filter([
                'at' => $event?->getCreatedAt()?->format(\DateTimeInterface::ATOM),
                'notes' => $event?->getData('notes'),
                'failureReasonCode' => $event?->getData('reason'),
                'contactName' => $task->isDone() ? $this->getSignatory($task) : null,
            ]);
        }, $this->delivery->getTasks()));
    }

    /**
     * The event that brought the task to its status, as recorded in its history
     */
    private function getStatusEvent(Task $task): ?TaskEvent
    {
        $name = match ($task->getStatus()) {
            Task::STATUS_DOING => TaskStarted::messageName(),
            Task::STATUS_DONE => TaskDone::messageName(),
            Task::STATUS_FAILED => TaskFailed::messageName(),
            default => null,
        };

        return is_null($name) ? null : $task->getLastEvent($name);
    }

    private function assertAcceptedAndNotPickedUp(): void
    {
        if (!$this->isAccepted()) {
            throw new \LogicException(sprintf('Subcontract request #%d is %s, not accepted', $this->id, $this->state->value));
        }

        if ($this->isPickedUp()) {
            throw new \LogicException(sprintf('Subcontract request #%d is already picked up', $this->id));
        }
    }

    private function assertPending(): void
    {
        if (!$this->isPending()) {
            throw new \LogicException(sprintf('Subcontract request #%d is %s, not pending', $this->id, $this->state->value));
        }
    }
}
