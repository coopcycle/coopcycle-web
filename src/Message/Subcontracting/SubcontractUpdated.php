<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

use AppBundle\Domain\NamedMessage;
use AppBundle\Domain\SilentEventInterface;

/**
 * Tells the dispatch boards that a subcontract changed, with its tasks as the
 * board shows them, so their badges follow. No notification in the top bar.
 */
class SubcontractUpdated implements NamedMessage, SilentEventInterface
{
    public static function messageName(): string
    {
        return 'subcontract:updated';
    }
}
