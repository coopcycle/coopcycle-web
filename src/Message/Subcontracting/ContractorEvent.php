<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

/**
 * An event we owe a contractor coop about one of its requests.
 *
 * The id is chosen when the event happens and kept across retries,
 * so the contractor can ignore an event it already processed.
 *
 * @see docs/subcontracting.md
 */
class ContractorEvent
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

    /**
     * @param int|null $taskId the task whose proof of delivery goes with the event,
     *                         added when sending so the image links are fresh
     */
    public function __construct(
        private string $id,
        private string $type,
        private int $requestId,
        private string $occurredAt,
        private array $data = [],
        private ?int $taskId = null,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getRequestId(): int
    {
        return $this->requestId;
    }

    public function getOccurredAt(): string
    {
        return $this->occurredAt;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function getTaskId(): ?int
    {
        return $this->taskId;
    }
}
