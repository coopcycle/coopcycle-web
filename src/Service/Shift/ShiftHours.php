<?php

namespace AppBundle\Service\Shift;

/**
 * Net duration of a period of work (a planned shift, or a reported
 * adjustment): wall-clock length minus the break, never negative.
 *
 * Shared by the payroll export and the reporting export so that both always
 * agree on what "an hour worked" is.
 */
final class ShiftHours
{
    public static function netMinutes(\DateTimeInterface $start, \DateTimeInterface $end, int $breakMinutes): int
    {
        $minutes = intdiv($end->getTimestamp() - $start->getTimestamp(), 60) - $breakMinutes;

        return max(0, $minutes);
    }

    public static function netHours(\DateTimeInterface $start, \DateTimeInterface $end, int $breakMinutes): float
    {
        $hours = ($end->getTimestamp() - $start->getTimestamp()) / 3600 - $breakMinutes / 60;

        return max(0.0, $hours);
    }
}
