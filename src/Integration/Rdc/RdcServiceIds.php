<?php

declare(strict_types=1);

namespace AppBundle\Integration\Rdc;

use AppBundle\Entity\Delivery;
use AppBundle\Service\Subcontracting\DeliveryRetrier;

/**
 * The service and the activity a delivery has on our BOL node: named after the
 * delivery and its pickup, or after the ones it does again.
 */
final class RdcServiceIds
{
    public static function getServiceId(Delivery $delivery): string
    {
        return self::getInherited($delivery, 'service_id') ?? sprintf('%s', $delivery->getId());
    }

    public static function getActivityId(Delivery $delivery): string
    {
        return self::getInherited($delivery, 'activity_id') ?? sprintf('%s.transport', $delivery->getPickup()?->getId());
    }

    private static function getInherited(Delivery $delivery, string $key): ?string
    {
        $metadata = $delivery->getMetadata();

        return isset($metadata[DeliveryRetrier::RETRY_OF_METADATA]) ? $metadata['rdc'][$key] ?? null : null;
    }
}
