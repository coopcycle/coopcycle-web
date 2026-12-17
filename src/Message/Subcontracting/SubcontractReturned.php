<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

use AppBundle\Domain\HumanReadableEventInterface;
use AppBundle\Domain\NamedMessage;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells our dispatchers that a subcontractor gave a delivery back to us
 * (it refused it, released it before pickup, cancelled it while our own cancel failed,
 * or refused our call so it never got it):
 * its tasks are theirs to assign again.
 */
class SubcontractReturned implements NamedMessage, HumanReadableEventInterface
{
    public function __construct(private Subcontract $subcontract)
    {
    }

    public static function messageName(): string
    {
        return 'subcontract:returned';
    }

    public function forHumans(TranslatorInterface $translator, ?UserInterface $user = null): string
    {
        $key = match ($this->subcontract->getState()) {
            SubcontractState::RELEASED => 'subcontracting.returned.released',
            SubcontractState::CANCELLED => 'subcontracting.returned.cancelled',
            SubcontractState::UNREACHABLE => 'subcontracting.returned.unreachable',
            default => 'subcontracting.returned.rejected',
        };

        return $translator->trans($key, [
            '%subcontractor%' => $this->subcontract->getSubcontractor()->getName(),
            '%delivery%' => $this->subcontract->getDeliveryNumber(),
            '%reason%' => $this->subcontract->getRejectionReason(),
        ]);
    }

    public function getData(): array
    {
        return [
            'subcontract' => $this->subcontract->getId(),
            'delivery' => $this->subcontract->getDelivery()->getId(),
            'state' => $this->subcontract->getState()->value,
            'tasks' => array_map(fn (Task $task): int => $task->getId(), $this->subcontract->getTasks()),
        ];
    }
}
