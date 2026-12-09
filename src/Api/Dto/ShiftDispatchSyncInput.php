<?php

namespace AppBundle\Api\Dto;

use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class ShiftDispatchSyncInput
{
    /**
     * The day opened in the dispatch dashboard.
     */
    #[Groups(['shift_dispatch_sync_create'])]
    #[Assert\NotBlank]
    #[Assert\Date]
    public ?string $date = null;
}
