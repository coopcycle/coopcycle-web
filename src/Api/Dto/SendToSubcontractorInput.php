<?php

declare(strict_types=1);

namespace AppBundle\Api\Dto;

use AppBundle\Entity\Task;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The tasks a dispatcher selected: the whole delivery they belong to is sent.
 */
final class SendToSubcontractorInput
{
    /**
     * @var Task[]
     */
    #[Assert\Count(min: 1)]
    #[Groups(['subcontractor_send'])]
    public array $tasks = [];
}
