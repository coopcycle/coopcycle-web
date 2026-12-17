<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

/**
 * Sends a subcontract to its subcontractor. Retried on failure: the subcontractor
 * receives it once, the subcontract id being its idempotency key.
 */
class SendSubcontract
{
    public function __construct(private string $subcontractId)
    {
    }

    public function getSubcontractId(): string
    {
        return $this->subcontractId;
    }
}
