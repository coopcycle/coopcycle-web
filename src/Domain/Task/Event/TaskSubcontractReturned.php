<?php

namespace AppBundle\Domain\Task\Event;

use AppBundle\Domain\DomainEvent;
use AppBundle\Domain\HasIconInterface;
use AppBundle\Domain\Task\Event;
use AppBundle\Entity\Task;

/**
 * The task came back to us from a subcontractor: refused, given back, expired…
 * Kept in the task's history with the subcontractor's reason, which our
 * dispatchers otherwise only see in a passing notification.
 */
class TaskSubcontractReturned extends Event implements DomainEvent, HasIconInterface
{
    public function __construct(
        Task $task,
        private string $subcontractor,
        private string $state,
        private ?string $reason = null,
    ) {
        parent::__construct($task);
    }

    public function toPayload()
    {
        return [
            'subcontractor' => $this->subcontractor,
            'state' => $this->state,
            'notes' => $this->reason,
        ];
    }

    public static function messageName(): string
    {
        return 'task:subcontract-returned';
    }

    public static function iconName()
    {
        return 'undo';
    }
}
