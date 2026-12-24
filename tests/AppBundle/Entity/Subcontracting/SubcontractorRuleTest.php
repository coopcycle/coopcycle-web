<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\SubcontractorRule;
use AppBundle\Entity\Task;
use AppBundle\Entity\Zone;
use PHPUnit\Framework\TestCase;

class SubcontractorRuleTest extends TestCase
{
    // 2026-12-14 is a Monday
    private const MONDAY = '2026-12-14';

    public function testAnEmptyRuleMatchesEverything(): void
    {
        $this->assertTrue((new SubcontractorRule())->matches($this->createDelivery()));
    }

    public function testMatchesTheStore(): void
    {
        $store = new Store();
        $rule = (new SubcontractorRule())->setStores([$store]);

        $this->assertTrue($rule->matches($this->createDelivery(store: $store)));
        $this->assertFalse($rule->matches($this->createDelivery(store: new Store())));
        $this->assertFalse($rule->matches($this->createDelivery()));
    }

    public function testEveryDropoffMustHaveAPostalCodeOfTheRule(): void
    {
        $rule = (new SubcontractorRule())->setPostalCodes(['75']);

        $this->assertTrue($rule->matches($this->createDelivery(dropoffs: [['75004', [48.857127, 2.354766]], ['75011', [48.859, 2.38]]])));
        $this->assertFalse($rule->matches($this->createDelivery(dropoffs: [['75004', [48.857127, 2.354766]], ['93100', [48.86, 2.44]]])));
    }

    public function testThePickupAddressDoesNotCount(): void
    {
        $rule = (new SubcontractorRule())->setPostalCodes(['75']);

        $this->assertTrue($rule->matches($this->createDelivery(pickupPostalCode: '93100')));
    }

    public function testThePickupMustHaveAPickupPostalCodeOfTheRule(): void
    {
        $rule = (new SubcontractorRule())->setPostalCodes(['75'])->setPickupPostalCodes(['75', '93100']);

        $this->assertTrue($rule->matches($this->createDelivery(pickupPostalCode: '75010')));
        $this->assertTrue($rule->matches($this->createDelivery(pickupPostalCode: '93100')));
        $this->assertFalse($rule->matches($this->createDelivery(pickupPostalCode: '69003')));
        // The dropoffs are still checked on their own
        $this->assertFalse($rule->matches($this->createDelivery(dropoffs: [['93100', [48.86, 2.44]]])));
    }

    public function testEveryDropoffMustBeInAZoneOfTheRule(): void
    {
        $zone = new Zone();
        $zone->setGeoJSON([
            'type' => 'Polygon',
            'coordinates' => [[
                [2.33, 48.85], [2.37, 48.85], [2.37, 48.87], [2.33, 48.87], [2.33, 48.85],
            ]],
        ]);
        $rule = (new SubcontractorRule())->setZones([$zone]);

        $this->assertTrue($rule->matches($this->createDelivery(dropoffs: [['75004', [48.857127, 2.354766]]])));
        $this->assertFalse($rule->matches($this->createDelivery(dropoffs: [['75004', [48.84, 2.36]]])));
    }

    public function testEveryTaskMustStartAndEndOnAWeekdayOfTheRule(): void
    {
        $rule = (new SubcontractorRule())->setWeekdays([1, 2]);

        $this->assertTrue($rule->matches($this->createDelivery(day: self::MONDAY)));
        $this->assertTrue($rule->matches($this->createDelivery(day: '2026-12-15')));
        $this->assertFalse($rule->matches($this->createDelivery(day: '2026-12-16')));

        // Picked up on Tuesday, dropped off on Wednesday
        $delivery = $this->createDelivery(day: '2026-12-15');
        $delivery->getDropoff()->setBefore(new \DateTime('2026-12-16 10:00'));
        $this->assertFalse($rule->matches($delivery));
    }

    public function testEveryCriterionMustMatch(): void
    {
        $store = new Store();
        $rule = (new SubcontractorRule())
            ->setStores([$store])
            ->setPostalCodes(['75'])
            ->setWeekdays([1]);

        $this->assertTrue($rule->matches($this->createDelivery(store: $store)));
        $this->assertFalse($rule->matches($this->createDelivery(store: $store, day: '2026-12-15')));
        $this->assertFalse($rule->matches($this->createDelivery(store: $store, dropoffs: [['93100', [48.86, 2.44]]])));
    }

    /**
     * @param array<array{0:string,1:array{0:float,1:float}}> $dropoffs postal code and coordinates
     */
    private function createDelivery(
        ?Store $store = null,
        array $dropoffs = [['75004', [48.857127, 2.354766]]],
        string $day = self::MONDAY,
        string $pickupPostalCode = '75010',
    ): Delivery {
        $pickup = $this->createTask(Task::TYPE_PICKUP, $pickupPostalCode, [48.87, 2.36], $day);
        $tasks = array_map(fn(array $dropoff) => $this->createTask(Task::TYPE_DROPOFF, $dropoff[0], $dropoff[1], $day), $dropoffs);

        $delivery = Delivery::createWithTasks($pickup, ...$tasks);
        if (null !== $store) {
            $delivery->setStore($store);
        }

        return $delivery;
    }

    /**
     * @param array{0:float,1:float} $latLng
     */
    private function createTask(string $type, string $postalCode, array $latLng, string $day): Task
    {
        $address = new Address();
        $address->setPostalCode($postalCode);
        $address->setGeo(new GeoCoordinates(...$latLng));

        $task = new Task();
        $task->setType($type);
        $task->setAddress($address);
        $task->setAfter(new \DateTime($day.' 09:00'));
        $task->setBefore(new \DateTime($day.' 12:00'));

        return $task;
    }
}
