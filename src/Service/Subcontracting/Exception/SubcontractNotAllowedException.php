<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * A delivery we can't hand to a subcontractor: disabled partner, loop, tasks already handed over or already started.
 *
 * The reason is one of the constants, for the dispatcher; the message is for the logs.
 */
class SubcontractNotAllowedException extends \RuntimeException
{
    public const DISABLED = 'disabled';
    public const SAME_INSTANCE = 'same_instance';
    public const LOOP = 'loop';
    public const ALREADY_HANDED_OVER = 'already_handed_over';
    public const STARTED = 'started';
    public const ADDRESS_REVIEW = 'address_review';

    public function __construct(private string $reason, string $message)
    {
        parent::__construct($message);
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
