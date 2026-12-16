<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

/**
 * Applies an event the subcontractor sent us, once it is stored.
 */
class ApplySubcontractEvent
{
    public function __construct(private string $eventId)
    {
    }

    public function getEventId(): string
    {
        return $this->eventId;
    }
}
