<?php

namespace AppBundle\Message\Task\Command;

use AppBundle\Entity\Task;

class MarkAsFailed
{
    private $task;
    private $notes;
    private $reason;
    private $contactName;

    /**
     * @param bool $incidentReported Whether an incident already tells why, so that it isn't reported again
     */
    public function __construct(Task $task, $notes = null, $contactName = null, $reason = null, private bool $incidentReported = false)
    {
        $this->task = $task;
        $this->notes = $notes;
        $this->contactName = $contactName;
        $this->reason = $reason;
    }

    public function getTask()
    {
        return $this->task;
    }

    public function getNotes()
    {
        return $this->notes;
    }

    public function getContactName()
    {
        return $this->contactName;
    }

    public function getReason(): mixed
    {
        return $this->reason;
    }

    public function isIncidentReported(): bool
    {
        return $this->incidentReported;
    }
}


