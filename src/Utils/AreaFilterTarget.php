<?php

declare(strict_types=1);

namespace AppBundle\Utils;

/**
 * Which address of a delivery has to be in the area for an instance to keep it.
 */
enum AreaFilterTarget: string
{
    case Pickup = 'pickup';
    case Dropoff = 'dropoff';
    // The pickup or the dropoff
    case Any = 'any';
    // The pickup and the dropoff
    case All = 'all';
}
