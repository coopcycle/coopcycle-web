<?php

namespace AppBundle\Api\Dto;

use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class DutyStatusInput
{
    #[Groups(['duty_status_update'])]
    #[Assert\NotNull]
    public ?bool $onDuty = null;
}
