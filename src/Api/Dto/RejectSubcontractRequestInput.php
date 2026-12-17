<?php

declare(strict_types=1);

namespace AppBundle\Api\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class RejectSubcontractRequestInput
{
    /**
     * Sent to the contractor, so its dispatchers know why.
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $reason = '';
}
