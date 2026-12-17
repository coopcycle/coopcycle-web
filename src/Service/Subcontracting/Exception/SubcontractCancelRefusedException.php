<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * Tasks handed to a subcontractor can't be cancelled now. The message is
 * translated, for our dispatchers.
 */
class SubcontractCancelRefusedException extends \RuntimeException
{
}
