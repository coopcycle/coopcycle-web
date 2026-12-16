<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use AppBundle\Entity\Subcontracting\Subcontractor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The subcontractors a dispatcher can send a delivery to, by name.
 */
class EnabledSubcontractorsProvider implements ProviderInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return Subcontractor[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return $this->entityManager->getRepository(Subcontractor::class)->findBy(['enabled' => true], ['name' => 'ASC']);
    }
}
