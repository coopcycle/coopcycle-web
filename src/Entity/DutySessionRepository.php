<?php

namespace AppBundle\Entity;

use Doctrine\ORM\EntityRepository;

class DutySessionRepository extends EntityRepository
{
    public function findOpenForUser(User $user): ?DutySession
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.user = :user')
            ->andWhere('d.endedAt IS NULL')
            ->setParameter('user', $user)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Sessions overlapping [start, end) — open sessions overlap as long as they
     * started before the end of the range.
     *
     * @param User[]|null $users restrict to these users (null = everyone)
     *
     * @return DutySession[]
     */
    public function findOverlappingRange(\DateTimeInterface $start, \DateTimeInterface $end, ?array $users = null): array
    {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.startedAt < :end')
            ->andWhere('d.endedAt IS NULL OR d.endedAt > :start')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('d.startedAt', 'ASC');

        if (null !== $users) {
            if (count($users) === 0) {
                return [];
            }
            $qb->andWhere('d.user IN (:users)')->setParameter('users', $users);
        }

        return $qb->getQuery()->getResult();
    }
}
