<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Catches up on events a subcontractor sent us but we never got.
 *
 * We ask the subcontractor where the request stands, and turn what differs
 * from our side into the events it would have sent. They are stored and
 * applied like received ones, so an event that arrives later changes nothing.
 * Their ids are derived from what they say: asking twice adds nothing.
 *
 * The answer has the proofs, the notes and the time of what is done, so
 * nothing but the ETAs is lost with a missed event.
 *
 * @see docs/subcontracting.md
 */
class SubcontractReconciler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubcontractorClient $client,
        private RequestPayloadBuilder $requestPayloadBuilder,
        private MessageBusInterface $messageBus,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * Subcontracts still waiting on the subcontractor, that heard nothing from it for a while.
     * A pending one is only asked about until it expires: its expiry takes over.
     *
     * @return Subcontract[]
     */
    public function findIdle(\DateTimeInterface $now, int $idleMinutes): array
    {
        $since = \DateTimeImmutable::createFromInterface($now)->modify(sprintf('-%d minutes', $idleMinutes));

        $recentEvents = $this->entityManager->createQueryBuilder()
            ->select('1')
            ->from(SubcontractEvent::class, 'e')
            ->where('e.subcontract = s')
            ->andWhere('e.createdAt >= :since');

        $qb = $this->entityManager->createQueryBuilder();

        return $qb
            ->select('s')
            ->from(Subcontract::class, 's')
            ->where('s.remoteId IS NOT NULL')
            ->andWhere($qb->expr()->orX(
                's.state = :accepted',
                $qb->expr()->andX('s.state = :pending', 's.expiresAt > :now'),
            ))
            ->andWhere('s.updatedAt < :since')
            ->andWhere($qb->expr()->not($qb->expr()->exists($recentEvents->getDQL())))
            ->setParameter('accepted', SubcontractState::ACCEPTED)
            ->setParameter('pending', SubcontractState::PENDING)
            ->setParameter('now', $now)
            ->setParameter('since', $since)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return int the number of events we had missed
     *
     * @throws ExceptionInterface when the subcontractor can't be reached, or answers an error
     */
    public function reconcile(Subcontract $subcontract, \DateTimeInterface $now): int
    {
        $remote = $this->client->get($subcontract);

        $missed = [];
        foreach ($this->getMissedEvents($subcontract, $remote) as [$type, $data]) {
            $event = $this->record($subcontract, $type, $data, $now);
            if (!is_null($event)) {
                $missed[] = $event;
            }
        }

        // Stored first: the worker applying them must find them
        $this->entityManager->flush();

        foreach ($missed as $event) {
            $this->messageBus->dispatch(new ApplySubcontractEvent($event->getId()));
        }

        $this->subcontractingLogger->info('Subcontract reconciled', [
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
            'remote_state' => $remote['state'] ?? null,
            'missed_events' => count($missed),
        ]);

        return count($missed);
    }

    /**
     * @return array<int,array{0:string,1:array}> in the order the subcontractor would have sent them
     */
    private function getMissedEvents(Subcontract $subcontract, array $remote): array
    {
        $state = $remote['state'] ?? null;
        $reason = $remote['rejectionReason'] ?? '';

        if ($subcontract->isPending()) {
            return match ($state) {
                'accepted' => [[SubcontractEvent::REQUEST_ACCEPTED, []], ...$this->getMissedTaskEvents($subcontract, $remote)],
                'rejected' => [[SubcontractEvent::REQUEST_REJECTED, ['reason' => $reason]]],
                // It expired or we withdrew it: our own expiry takes care of it
                default => [],
            };
        }

        return match ($state) {
            'accepted' => $this->getMissedTaskEvents($subcontract, $remote),
            'released' => [[SubcontractEvent::REQUEST_RELEASED, ['reason' => $reason]]],
            'cancelled' => [[SubcontractEvent::REQUEST_CANCELLED, []]],
            default => [],
        };
    }

    /**
     * @return array<int,array{0:string,1:array}>
     */
    private function getMissedTaskEvents(Subcontract $subcontract, array $remote): array
    {
        $ours = [];
        foreach ($subcontract->getTasks() as $task) {
            $ours[$this->requestPayloadBuilder->getRef($task)] = $task->getStatus();
        }

        $events = [];
        foreach ($remote['tasks'] ?? [] as $remoteTask) {
            $ref = $remoteTask['ref'] ?? '';
            $status = $ours[$ref] ?? null;

            // Not ours, or already where it can go no further
            if (is_null($status) || in_array($status, [Task::STATUS_DONE, Task::STATUS_FAILED, Task::STATUS_CANCELLED], true)) {
                continue;
            }

            $type = match ($remoteTask['status'] ?? null) {
                Task::STATUS_DOING => Task::STATUS_DOING === $status ? null : SubcontractEvent::TASK_STARTED,
                Task::STATUS_DONE => SubcontractEvent::TASK_DONE,
                Task::STATUS_FAILED => SubcontractEvent::TASK_FAILED,
                default => null,
            };

            if (!is_null($type)) {
                // The rest has the names it has in the events
                $events[] = [$type, array_diff_key($remoteTask, ['status' => true])];
            }
        }

        return $events;
    }

    private function record(Subcontract $subcontract, string $type, array $data, \DateTimeInterface $now): ?SubcontractEvent
    {
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, sprintf('reconcile:%s:%s:%s', $subcontract->getId(), $type, $data['ref'] ?? ''))->toString();

        if (!is_null($this->entityManager->find(SubcontractEvent::class, $id))) {
            return null;
        }

        if (isset($data['ref']) && !isset($data['at'])) {
            $data['at'] = \DateTimeImmutable::createFromInterface($now)->format(\DateTimeInterface::ATOM);
        }

        $event = new SubcontractEvent($id, $subcontract, $type, \DateTime::createFromInterface($now), $data);
        $this->entityManager->persist($event);

        return $event;
    }
}
