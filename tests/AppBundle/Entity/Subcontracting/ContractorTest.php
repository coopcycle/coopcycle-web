<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\ClosingRule;
use AppBundle\Entity\Subcontracting\AcceptanceRule;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Task;
use AppBundle\Entity\Zone;
use PHPUnit\Framework\TestCase;

class ContractorTest extends TestCase
{
    public function testEventsUrlIsBuiltFromTheBaseUrl(): void
    {
        $contractor = (new Contractor())->setBaseUrl('https://a.coopcycle.org/');

        $this->assertSame('https://a.coopcycle.org', $contractor->getBaseUrl());
        $this->assertSame('a.coopcycle.org', $contractor->getHost());
        $this->assertSame('https://a.coopcycle.org/api/subcontracting/events', $contractor->getEventsUrl());
    }

    public function testIsClosedOnAClosedWeekday(): void
    {
        $contractor = (new Contractor())->setClosedWeekdays([1]);

        // 2026-12-07 is a Monday
        $this->assertTrue($contractor->isClosedFor($this->createTask('2026-12-07 10:00', '2026-12-07 11:00')));
        $this->assertFalse($contractor->isClosedFor($this->createTask('2026-12-08 10:00', '2026-12-08 11:00')));
    }

    public function testIsClosedWhenATaskEndsOnAClosedWeekday(): void
    {
        $contractor = (new Contractor())->setClosedWeekdays([1]);

        $this->assertTrue($contractor->isClosedFor(
            $this->createTask('2026-12-05 10:00', '2026-12-05 11:00'),
            $this->createTask('2026-12-06 23:00', '2026-12-07 01:00'),
        ));
    }

    public function testIsClosedDuringAClosedPeriod(): void
    {
        $closingRule = new ClosingRule();
        $closingRule->setStartDate(new \DateTime('2026-12-24 00:00'));
        $closingRule->setEndDate(new \DateTime('2026-12-27 00:00'));

        $contractor = new Contractor();
        $contractor->addClosingRule($closingRule);

        $this->assertTrue($contractor->isClosedFor($this->createTask('2026-12-24 10:00', '2026-12-24 11:00')));
        $this->assertFalse($contractor->isClosedFor($this->createTask('2026-12-27 10:00', '2026-12-27 11:00')));
    }

    public function testDoesNotAcceptAutomaticallyWithoutRules(): void
    {
        $contractor = new Contractor();

        $this->assertFalse($contractor->acceptsAutomatically($this->createDropoff('75004', [48.857127, 2.354766])));
    }

    public function testAcceptsAutomaticallyWhenEveryDropoffMatchesARule(): void
    {
        $contractor = new Contractor();
        $contractor->addAcceptanceRule((new AcceptanceRule())->setPostalCodes(['75']));

        $this->assertTrue($contractor->acceptsAutomatically(
            $this->createDropoff('75004', [48.857127, 2.354766]),
            $this->createDropoff('75011', [48.859, 2.38]),
        ));
        $this->assertFalse($contractor->acceptsAutomatically(
            $this->createDropoff('75004', [48.857127, 2.354766]),
            $this->createDropoff('93100', [48.86, 2.44]),
        ));
    }

    public function testAcceptsAutomaticallyWhenEveryCriterionOfTheRuleMatches(): void
    {
        $zone = new Zone();
        $zone->setGeoJSON([
            'type' => 'Polygon',
            'coordinates' => [[
                [2.33, 48.85], [2.37, 48.85], [2.37, 48.87], [2.33, 48.87], [2.33, 48.85],
            ]],
        ]);

        $contractor = new Contractor();
        $contractor->addAcceptanceRule(
            (new AcceptanceRule())->setZones([$zone])->setPostalCodes(['75004'])
        );

        $this->assertTrue($contractor->acceptsAutomatically($this->createDropoff('75004', [48.857127, 2.354766])));
        // In the zone, another postal code
        $this->assertFalse($contractor->acceptsAutomatically($this->createDropoff('75003', [48.862, 2.36])));
        // Same postal code, out of the zone
        $this->assertFalse($contractor->acceptsAutomatically($this->createDropoff('75004', [48.84, 2.36])));
    }

    private function createTask(string $after, string $before): Task
    {
        $task = new Task();
        $task->setAfter(new \DateTime($after));
        $task->setBefore(new \DateTime($before));

        return $task;
    }

    private function createDropoff(string $postalCode, array $latLng): Task
    {
        $address = new Address();
        $address->setPostalCode($postalCode);
        $address->setGeo(new GeoCoordinates(...$latLng));

        $task = new Task();
        $task->setType(Task::TYPE_DROPOFF);
        $task->setAddress($address);

        return $task;
    }
}
