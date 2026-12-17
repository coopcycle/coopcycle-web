<?php

declare(strict_types=1);

namespace AppBundle\Enum;

/**
 * How the price sent to a subcontractor is set.
 *
 * - SHARE: a percentage of the contractor's own price, before tax.
 * - SUBCONTRACTOR_PRICING: no price is sent, the subcontractor prices the
 *   delivery with the pricing rules of the store it created for the contractor.
 */
enum SubcontractingPriceMode: string
{
    case SHARE = 'share';
    case SUBCONTRACTOR_PRICING = 'subcontractor_pricing';
}
