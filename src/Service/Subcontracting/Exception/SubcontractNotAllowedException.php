<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * A delivery we can't hand to a subcontractor: disabled partner, loop, tasks already handed over or already started.
 */
class SubcontractNotAllowedException extends \RuntimeException
{
}
