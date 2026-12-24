<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractEvent;

/**
 * An event the subcontractor sent us was applied, and what followed on our
 * tasks and orders was handled too.
 */
class SubcontractEventApplied
{
    public function __construct(private SubcontractEvent $event)
    {
    }

    public function getEvent(): SubcontractEvent
    {
        return $this->event;
    }
}
