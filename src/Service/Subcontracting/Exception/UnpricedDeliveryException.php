<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting\Exception;

/**
 * A delivery without a price is never handed over: we must not owe a subcontractor for a delivery we may not bill. An incident is opened on its pickup.
 */
class UnpricedDeliveryException extends \RuntimeException
{
}
