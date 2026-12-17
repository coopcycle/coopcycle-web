<?php

declare(strict_types=1);

namespace AppBundle\Enum;

/**
 * Where a delivery we handed to a subcontractor coop stands.
 *
 * PENDING until the subcontractor answers. REJECTED, EXPIRED, WITHDRAWN,
 * RELEASED and UNREACHABLE give the tasks back to us. ACCEPTED ends with COMPLETED, FAILED or
 * CANCELLED.
 *
 * @see docs/subcontracting.md
 */
enum SubcontractState: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';
    case EXPIRED = 'expired';
    case WITHDRAWN = 'withdrawn';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case RELEASED = 'released';
    // The subcontractor refused our call (wrong or revoked credentials, bad request): it never got the request
    case UNREACHABLE = 'unreachable';

    public function isFinal(): bool
    {
        return !in_array($this, [self::PENDING, self::ACCEPTED], true);
    }
}
