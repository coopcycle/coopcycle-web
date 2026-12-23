<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

/**
 * An event the subcontractor sent us about one of our subcontracts.
 *
 * Its id is the one the subcontractor chose, kept across its retries:
 * an event we already have is not applied twice.
 *
 * @see docs/subcontracting.md
 */
class SubcontractEvent
{
    public const REQUEST_ACCEPTED = 'request.accepted';
    public const REQUEST_REJECTED = 'request.rejected';
    public const REQUEST_RELEASED = 'request.released';
    public const REQUEST_CANCELLED = 'request.cancelled';
    public const TASK_STARTED = 'task.started';
    public const TASK_DONE = 'task.done';
    public const TASK_FAILED = 'task.failed';
    public const TASK_INCIDENT = 'task.incident';
    public const TASK_ETA = 'task.eta';
    public const TASK_IMAGES = 'task.images';

    private ?\DateTimeInterface $appliedAt = null;

    private \DateTimeInterface $createdAt;

    public function __construct(
        private string $id,
        private Subcontract $subcontract,
        private string $type,
        private \DateTimeInterface $occurredAt,
        private array $data,
    ) {
        $this->createdAt = new \DateTime();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubcontract(): Subcontract
    {
        return $this->subcontract;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getOccurredAt(): \DateTimeInterface
    {
        return $this->occurredAt;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function isApplied(): bool
    {
        return !is_null($this->appliedAt);
    }

    public function applied(\DateTimeInterface $at): void
    {
        $this->appliedAt = $at;
    }
}
