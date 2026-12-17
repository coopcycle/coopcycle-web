<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

use AppBundle\Domain\NamedMessage;
use AppBundle\Domain\SilentEventInterface;

/**
 * Tells the dispatch boards that a request from a contractor came in or was
 * answered, so the list of requests follows without waiting for its next poll.
 * Requests expire within minutes: a new one must not wait.
 */
class SubcontractRequestUpdated implements NamedMessage, SilentEventInterface
{
    public static function messageName(): string
    {
        return 'subcontract_request:updated';
    }
}
