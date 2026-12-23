<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * A delivery can't be done again. The reason is the end of a translation key,
 * subcontracting.retry.error.*
 */
class DeliveryNotRetryableException extends \RuntimeException
{
    public function __construct(private string $reason)
    {
        parent::__construct(sprintf('Delivery can\'t be retried: %s', $reason));
    }

    public function getTranslationKey(): string
    {
        return sprintf('subcontracting.retry.error.%s', $this->reason);
    }
}
