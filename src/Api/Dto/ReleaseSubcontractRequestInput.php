<?php

declare(strict_types=1);

namespace AppBundle\Api\Dto;

use AppBundle\Entity\Task;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A task of the delivery a dispatcher gives back: the board knows tasks,
 * not requests.
 */
final class ReleaseSubcontractRequestInput
{
    #[Assert\NotNull]
    #[Groups(['subcontract_request_release'])]
    public ?Task $task = null;

    /**
     * Sent to the contractor, so its dispatchers know why.
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Groups(['subcontract_request_release'])]
    public string $reason = '';
}
