<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * An event about a task came before we applied the subcontractor's acceptance.
 * Thrown so the event is retried once the acceptance is applied.
 */
class SubcontractNotAcceptedException extends \RuntimeException
{
}
