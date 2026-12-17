<?php

declare(strict_types=1);

namespace AppBundle\Service\Eta;

use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Exception\RoutingUnavailableException;
use AppBundle\Service\RoutingInterface;

/**
 * When does the courier arrive at each of the tasks left on their route?
 *
 * The routing engine gives the duration of each leg. A courier who arrives
 * before a task's time window opens waits for it, so an ETA is never earlier
 * than the task's `doneAfter`.
 *
 * Neither the database nor the clock are read here: the caller picks the
 * tasks, the origin and "now".
 */
class EtaCalculator
{
    public function __construct(
        private readonly RoutingInterface $routing,
    ) {
    }

    /**
     * @param array<int,Task> $tasks the tasks left, in the order the courier does them
     * @param GeoCoordinates|null $origin where the courier leaves from, when it is known
     *
     * @return array<int,\DateTimeImmutable> the ETA of each task, in the same order
     *
     * @throws RoutingUnavailableException
     */
    public function calculate(array $tasks, ?GeoCoordinates $origin, \DateTimeImmutable $now): array
    {
        if (empty($tasks)) {
            return [];
        }

        $tasks = array_values($tasks);
        $stops = array_map(fn(Task $task) => $task->getAddress()->getGeo(), $tasks);

        // Without an origin, the courier is already at the first task when the route starts
        $legs = is_null($origin) ?
            [0, ...$this->getLegDurations($stops)] : $this->getLegDurations([$origin, ...$stops]);

        //NOTE: no time is spent at a stop, we have nothing to estimate it from yet
        $etas = [];
        $clock = $now;
        foreach ($tasks as $i => $task) {
            $clock = $this->waitForTimeWindow($task, $clock->modify(sprintf('+%d seconds', round($legs[$i]))));
            $etas[] = $clock;
        }

        return $etas;
    }

    private function waitForTimeWindow(Task $task, \DateTimeImmutable $arrival): \DateTimeImmutable
    {
        $after = $task->getAfter();
        if (is_null($after) || $arrival >= $after) {
            return $arrival;
        }

        return \DateTimeImmutable::createFromMutable($after);
    }

    /**
     * @param array<int,GeoCoordinates> $coordinates
     *
     * @return array<int,int|float> the duration of each leg, in seconds
     *
     * @throws RoutingUnavailableException
     */
    private function getLegDurations(array $coordinates): array
    {
        if (count($coordinates) < 2) {
            return [];
        }

        try {
            $response = $this->routing->route(...$coordinates);
        } catch (\Exception $e) {
            throw new RoutingUnavailableException(
                sprintf('Routing failed for %d stops: %s', count($coordinates), $e->getMessage()), 0, $e
            );
        }

        $legs = array_values(array_filter(
            $response['routes'][0]['legs'] ?? [],
            fn(array $leg) => is_int($leg['duration'] ?? null) || is_float($leg['duration'] ?? null)
        ));

        // The crow-flies fallback answers without legs, when the routing engine is down.
        // Asking it again for each leg would only wait for the engine N more times.
        if (count($legs) !== count($coordinates) - 1) {
            throw new RoutingUnavailableException(
                sprintf('Routing returned %d legs for %d stops', count($legs), count($coordinates))
            );
        }

        return array_map(fn(array $leg) => $leg['duration'], $legs);
    }
}
