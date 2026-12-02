<?php

declare(strict_types=1);

namespace AppBundle\Utils;

use AppBundle\Entity\Address;
use AppBundle\Entity\Zone;

/**
 * The area of an instance, when several instances receive the same deliveries:
 * zones and/or postal code prefixes.
 *
 * The zone decides when the address has coordinates, as it is the precise
 * definition of the area. The postal code is the fallback, for an address the
 * geocoder couldn't place or when there are no zones.
 */
class AreaFilter
{
    /**
     * @param array<int,Zone> $zones
     */
    public function __construct(
        private readonly PostalCodeFilter $postalCodeFilter,
        private readonly array $zones,
        private readonly AreaFilterTarget $target,
    ) {}

    public function isEnabled(): bool
    {
        return !empty($this->zones) || $this->postalCodeFilter->isEnabled();
    }

    /**
     * Whether the address is in the area, or null when there is nothing to
     * check it with: no coordinates for the zones and no postal code.
     */
    public function contains(?Address $address): ?bool
    {
        if (is_null($address)) {
            return null;
        }

        if (!empty($this->zones) && !is_null($address->getGeo())) {
            return !empty(array_filter($this->zones, fn(Zone $zone) => $zone->containsAddress($address)));
        }

        $postalCode = trim($address->getPostalCode() ?? '');
        if ($this->postalCodeFilter->isEnabled() && !empty($postalCode)) {
            return $this->postalCodeFilter->matches($postalCode);
        }

        return null;
    }

    /**
     * Whether a delivery between these addresses is kept, or null when none
     * of the addresses the target looks at can be checked.
     *
     * An address that can't be checked doesn't count: with "any", the other
     * one decides; with "all", only the ones that can be checked have to match.
     */
    public function keeps(?Address $pickup, ?Address $dropoff): ?bool
    {
        $addresses = match ($this->target) {
            AreaFilterTarget::Pickup => [$pickup],
            AreaFilterTarget::Dropoff => [$dropoff],
            AreaFilterTarget::Any, AreaFilterTarget::All => [$pickup, $dropoff],
        };

        $results = array_filter(
            array_map(fn(?Address $address) => $this->contains($address), $addresses),
            fn(?bool $result) => !is_null($result)
        );

        if (empty($results)) {
            return null;
        }

        if ($this->target === AreaFilterTarget::All) {
            return !in_array(false, $results, true);
        }

        return in_array(true, $results, true);
    }
}
