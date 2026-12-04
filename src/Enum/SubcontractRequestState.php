<?php

declare(strict_types=1);

namespace AppBundle\Enum;

/**
 * Where a request received from a contractor coop stands.
 *
 * Only PENDING requests can change state. Once ACCEPTED, the request has a
 * delivery, and its progress lives on the delivery's tasks.
 *
 * @see docs/subcontracting.md
 */
enum SubcontractRequestState: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';
    case EXPIRED = 'expired';
    case WITHDRAWN = 'withdrawn';
    case CANCELLED = 'cancelled';
    case RELEASED = 'released';
}
