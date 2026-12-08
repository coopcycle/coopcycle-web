<?php

namespace AppBundle\Api\Dto;

use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class ShiftTimeValidationInput
{
    /**
     * Lines to validate: [{assignment: int, startsAt?, endsAt?, breakMinutes?, comment?}].
     * Omitted times default to the clock-in/clock-out of the duty sessions.
     * startsAt/endsAt use the same local wall-clock format as report_time.
     *
     * Deserialized straight from the request body, so the shape is NOT
     * guaranteed — the processor validates each entry at runtime.
     *
     * @var array<int, mixed>
     */
    #[Groups(['shift_time_validation'])]
    #[Assert\NotBlank]
    public array $entries = [];
}
