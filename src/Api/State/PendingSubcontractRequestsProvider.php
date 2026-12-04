<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Enum\SubcontractRequestState;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The requests a dispatcher can still accept, soonest to expire first.
 */
class PendingSubcontractRequestsProvider implements ProviderInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return SubcontractRequest[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return $this->entityManager->getRepository(SubcontractRequest::class)
            ->createQueryBuilder('r')
            ->andWhere('r.state = :state')
            ->andWhere('r.expiresAt > :now')
            ->setParameter('state', SubcontractRequestState::PENDING)
            ->setParameter('now', Carbon::now())
            ->orderBy('r.expiresAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
