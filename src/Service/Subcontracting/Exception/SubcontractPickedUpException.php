<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * The subcontractor refused to cancel: it has picked the delivery up,
 * or it no longer does it.
 */
class SubcontractPickedUpException extends \RuntimeException
{
}
