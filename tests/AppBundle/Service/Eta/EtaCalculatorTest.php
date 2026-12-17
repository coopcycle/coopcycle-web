<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Eta;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Exception\RoutingUnavailableException;
use AppBundle\Service\Eta\EtaCalculator;
use AppBundle\Service\RoutingInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class EtaCalculatorTest extends TestCase
{
    use ProphecyTrait;

    private $routing;

    public function setUp(): void
    {
        // PROPHESIZE
        $this->routing = $this->prophesize(RoutingInterface::class);
    }

    private function createTask(GeoCoordinates $geo, string $after, string $before): Task
    {
        $address = new Address();
        $address->setGeo($geo);

        $task = new Task();
        $task->setAddress($address);
        $task->setAfter(new \DateTime($after));
        $task->setBefore(new \DateTime($before));

        return $task;
    }

    /**
     * @param array<int,int|float> $durations
     */
    private function createRouteResponse(array $durations): array
    {
        return [
            'code' => 'Ok',
            'routes' => [
                [
                    'distance' => 1000,
                    'duration' => array_sum($durations),
                    'legs' => array_map(fn(int|float $duration) => ['distance' => 500, 'duration' => $duration], $durations),
                ],
            ],
        ];
    }

    public function testEtasAddUpLegDurationsFromCourierPosition(): void
    {
        $courier = new GeoCoordinates(48.8566, 2.3522);
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);

        $pickup = $this->createTask($pickupGeo, '2026-12-04 08:00:00', '2026-12-04 10:00:00');
        $dropoff = $this->createTask($dropoffGeo, '2026-12-04 08:00:00', '2026-12-04 11:00:00');

        $this->routing->route($courier, $pickupGeo, $dropoffGeo)
            ->willReturn($this->createRouteResponse([300.4, 599.6]));

        $calculator = new EtaCalculator($this->routing->reveal());

        $etas = $calculator->calculate([$pickup, $dropoff], $courier, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertEquals([
            new \DateTimeImmutable('2026-12-04 09:05:00'),
            new \DateTimeImmutable('2026-12-04 09:15:00'),
        ], $etas);
    }

    public function testCourierWaitsForTimeWindowToOpen(): void
    {
        $courier = new GeoCoordinates(48.8566, 2.3522);
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);
        $otherDropoffGeo = new GeoCoordinates(48.8800, 2.3000);

        $pickup = $this->createTask($pickupGeo, '2026-12-04 08:00:00', '2026-12-04 10:00:00');
        // Opens long after the courier gets there
        $dropoff = $this->createTask($dropoffGeo, '2026-12-04 10:00:00', '2026-12-04 11:00:00');
        $otherDropoff = $this->createTask($otherDropoffGeo, '2026-12-04 08:00:00', '2026-12-04 12:00:00');

        $this->routing->route($courier, $pickupGeo, $dropoffGeo, $otherDropoffGeo)
            ->willReturn($this->createRouteResponse([300, 600, 120]));

        $calculator = new EtaCalculator($this->routing->reveal());

        $etas = $calculator->calculate([$pickup, $dropoff, $otherDropoff], $courier, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertEquals([
            new \DateTimeImmutable('2026-12-04 09:05:00'),
            new \DateTimeImmutable('2026-12-04 10:00:00'),
            // The next leg starts once the courier has waited
            new \DateTimeImmutable('2026-12-04 10:02:00'),
        ], $etas);
    }

    public function testWithoutOriginRouteStartsAtFirstTimeWindow(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);

        $pickup = $this->createTask($pickupGeo, '2026-12-04 14:00:00', '2026-12-04 15:00:00');
        $dropoff = $this->createTask($dropoffGeo, '2026-12-04 14:00:00', '2026-12-04 16:00:00');

        $this->routing->route($pickupGeo, $dropoffGeo)
            ->willReturn($this->createRouteResponse([900]));

        $calculator = new EtaCalculator($this->routing->reveal());

        $etas = $calculator->calculate([$pickup, $dropoff], null, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertEquals([
            new \DateTimeImmutable('2026-12-04 14:00:00'),
            new \DateTimeImmutable('2026-12-04 14:15:00'),
        ], $etas);
    }

    public function testWithoutOriginEtaIsNeverInThePast(): void
    {
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);

        // The time window opened an hour ago
        $pickup = $this->createTask($pickupGeo, '2026-12-04 08:00:00', '2026-12-04 10:00:00');

        $this->routing->route(Argument::cetera())->shouldNotBeCalled();

        $calculator = new EtaCalculator($this->routing->reveal());

        $etas = $calculator->calculate([$pickup], null, new \DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertEquals([
            new \DateTimeImmutable('2026-12-04 09:00:00'),
        ], $etas);
    }

    public function testNoTasksNoRouting(): void
    {
        $this->routing->route(Argument::cetera())->shouldNotBeCalled();

        $calculator = new EtaCalculator($this->routing->reveal());

        $this->assertSame([], $calculator->calculate([], new GeoCoordinates(48.8566, 2.3522), new \DateTimeImmutable('2026-12-04 09:00:00')));
    }

    public function testRoutingEngineFailure(): void
    {
        $courier = new GeoCoordinates(48.8566, 2.3522);
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);

        $pickup = $this->createTask($pickupGeo, '2026-12-04 08:00:00', '2026-12-04 10:00:00');

        $this->routing->route($courier, $pickupGeo)
            ->willThrow(new \RuntimeException('Connection refused'));

        $calculator = new EtaCalculator($this->routing->reveal());

        $this->expectException(RoutingUnavailableException::class);
        $this->expectExceptionMessage('Routing failed for 2 stops: Connection refused');

        $calculator->calculate([$pickup], $courier, new \DateTimeImmutable('2026-12-04 09:00:00'));
    }

    public function testCrowFliesFallbackIsNotTrusted(): void
    {
        $courier = new GeoCoordinates(48.8566, 2.3522);
        $pickupGeo = new GeoCoordinates(48.8606, 2.3376);
        $dropoffGeo = new GeoCoordinates(48.8738, 2.2950);

        $pickup = $this->createTask($pickupGeo, '2026-12-04 08:00:00', '2026-12-04 10:00:00');
        $dropoff = $this->createTask($dropoffGeo, '2026-12-04 08:00:00', '2026-12-04 11:00:00');

        // This is what Routing\Fallback::route() answers when the engine is down
        $this->routing->route($courier, $pickupGeo, $dropoffGeo)
            ->willReturn([
                'code' => 'Ok',
                'routes' => [
                    ['geometry' => '', 'distance' => 3500, 'duration' => 812],
                ],
            ]);

        $calculator = new EtaCalculator($this->routing->reveal());

        $this->expectException(RoutingUnavailableException::class);
        $this->expectExceptionMessage('Routing returned 0 legs for 3 stops');

        $calculator->calculate([$pickup, $dropoff], $courier, new \DateTimeImmutable('2026-12-04 09:00:00'));
    }
}
