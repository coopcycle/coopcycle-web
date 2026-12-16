<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * The subcontractor has already accepted the request we tried to withdraw.
 */
class RequestAlreadyAcceptedException extends \RuntimeException
{
}
