<?php

namespace AppBundle\Api\Dto;

use AppBundle\Entity\LocalBusiness;
use Symfony\Component\Serializer\Annotation\Groups;

final class CustomerInsightsDto
{
    #[Groups(["customer"])]
    public int $averageOrderTotal = 0;

    #[Groups(["customer"])]
    public ?\DateTimeInterface $firstOrderedAt;

    #[Groups(["customer"])]
    public ?\DateTimeInterface $lastOrderedAt;

    #[Groups(["customer"])]
    public int $numberOfOrders = 0;

    #[Groups(["customer"])]
    public ?LocalBusiness $favoriteRestaurant;

    /**
     * Null -- rather than 0 -- when the loyalty program isn't enabled for
     * this deployment, so consumers can tell "no points" from "no program"
     * and leave the whole thing out.
     */
    #[Groups(["customer"])]
    public ?int $loyaltyPointsBalance = null;
}
