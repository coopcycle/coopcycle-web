<?php

declare(strict_types=1);

namespace AppBundle\Exception;

/**
 * The routing engine could not give the durations of a route: it is down,
 * or only the crow-flies fallback answered.
 */
class RoutingUnavailableException extends \Exception
{
}
