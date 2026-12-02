<?php

declare(strict_types=1);

namespace Tests\AppBundle\Utils;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Zone;
use AppBundle\Utils\AreaFilter;
use AppBundle\Utils\AreaFilterTarget;
use AppBundle\Utils\PostalCodeFilter;
use PHPUnit\Framework\TestCase;

class AreaFilterTest extends TestCase
{
    // A square around Montreuil (93100)
    private const MONTREUIL_ZONE = [
        'type' => 'Polygon',
        'coordinates' => [[[2.42, 48.85], [2.48, 48.85], [2.48, 48.88], [2.42, 48.88], [2.42, 48.85]]],
    ];

    public function testItIsDisabledWithoutZonesNorPostalCodes(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter([]), [], AreaFilterTarget::Any);

        $this->assertFalse($filter->isEnabled());
        $this->assertTrue((new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::Any))->isEnabled());
        $this->assertTrue((new AreaFilter(new PostalCodeFilter([]), [$this->montreuil()], AreaFilterTarget::Any))->isEnabled());
    }

    public function testTheZoneDecidesForAnAddressWithCoordinates(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93100']), [$this->montreuil()], AreaFilterTarget::Any);

        $this->assertTrue($filter->contains($this->address('93100', 48.862, 2.441)));
        // In Paris 11e, whatever its postal code says
        $this->assertFalse($filter->contains($this->address('93100', 48.859, 2.380)));
    }

    public function testThePostalCodeIsTheFallbackForAnAddressWithoutCoordinates(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93100']), [$this->montreuil()], AreaFilterTarget::Any);

        $this->assertTrue($filter->contains($this->address('93100')));
        $this->assertFalse($filter->contains($this->address('75011')));
    }

    public function testThePostalCodeDecidesWithoutZones(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::Any);

        $this->assertTrue($filter->contains($this->address('93100', 48.859, 2.380)));
        $this->assertFalse($filter->contains($this->address('75011', 48.862, 2.441)));
    }

    public function testAnAddressWithNothingToCheckIsUnknown(): void
    {
        $zonesOnly = new AreaFilter(new PostalCodeFilter([]), [$this->montreuil()], AreaFilterTarget::Any);
        $postalCodesOnly = new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::Any);

        // No coordinates for the zones, no postal code for the prefixes
        $this->assertNull($zonesOnly->contains($this->address('93100')));
        $this->assertNull($postalCodesOnly->contains($this->address(null, 48.862, 2.441)));
        $this->assertNull($postalCodesOnly->contains(null));
    }

    public function testUntrustedCoordinatesFallBackOnThePostalCodes(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93100']), [$this->montreuil()]);

        // No coordinates to check the zones with, e.g. a geocoding fallback
        $this->assertTrue($filter->containsLocation(null, '93100'));
        $this->assertFalse($filter->containsLocation(null, '75011'));
        $this->assertTrue($filter->containsLocation(new GeoCoordinates(48.862, 2.441), '75011'));
    }

    public function testTheOtherPostalCodesAreCheckedToo(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['75020']), []);

        // The geocoded one doesn't match, the transporter's one does
        $this->assertTrue($filter->containsLocation(null, '75011', '75020'));
        $this->assertFalse($filter->containsLocation(null, '75011', '75019'));
        // Without the geocoded one there is nothing to check
        $this->assertNull($filter->containsLocation(null, '', '75020'));
    }

    public function testPickupOnlyLooksAtThePickup(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::Pickup);

        $this->assertTrue($filter->keeps($this->address('93100'), $this->address('75011')));
        $this->assertFalse($filter->keeps($this->address('75011'), $this->address('93100')));
        $this->assertNull($filter->keeps($this->address(null), $this->address('93100')));
    }

    public function testDropoffOnlyLooksAtTheDropoff(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::Dropoff);

        $this->assertTrue($filter->keeps($this->address('75011'), $this->address('93100')));
        $this->assertFalse($filter->keeps($this->address('93100'), $this->address('75011')));
        $this->assertNull($filter->keeps($this->address('93100'), $this->address(null)));
    }

    public function testAnyKeepsADeliveryWhenOneAddressIsInTheArea(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::Any);

        $this->assertTrue($filter->keeps($this->address('93100'), $this->address('75011')));
        $this->assertTrue($filter->keeps($this->address('75011'), $this->address('93100')));
        $this->assertFalse($filter->keeps($this->address('75011'), $this->address('92120')));
        // The address that can be checked decides
        $this->assertFalse($filter->keeps($this->address(null), $this->address('75011')));
        $this->assertNull($filter->keeps($this->address(null), $this->address(null)));
    }

    public function testAllKeepsADeliveryWhenBothAddressesAreInTheArea(): void
    {
        $filter = new AreaFilter(new PostalCodeFilter(['93']), [], AreaFilterTarget::All);

        $this->assertTrue($filter->keeps($this->address('93100'), $this->address('93170')));
        $this->assertFalse($filter->keeps($this->address('93100'), $this->address('75011')));
        $this->assertFalse($filter->keeps($this->address('75011'), $this->address('93100')));
        // Only the address that can be checked has to match
        $this->assertTrue($filter->keeps($this->address('93100'), $this->address(null)));
        $this->assertNull($filter->keeps($this->address(null), $this->address(null)));
    }

    private function montreuil(): Zone
    {
        $zone = new Zone();
        $zone->setName('Montreuil');
        $zone->setGeoJSON(self::MONTREUIL_ZONE);

        return $zone;
    }

    private function address(?string $postalCode, ?float $latitude = null, ?float $longitude = null): Address
    {
        $address = new Address();
        $address->setPostalCode($postalCode);
        if (!is_null($latitude) && !is_null($longitude)) {
            $address->setGeo(new GeoCoordinates($latitude, $longitude));
        }

        return $address;
    }
}
