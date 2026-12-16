<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

/**
 * Takes a subcontract back when the subcontractor did not answer in time.
 */
class ExpireSubcontract
{
    public function __construct(private string $subcontractId)
    {
    }

    public function getSubcontractId(): string
    {
        return $this->subcontractId;
    }
}
