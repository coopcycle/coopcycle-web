<?php

declare(strict_types=1);

namespace AppBundle\Controller\Api;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Message\Subcontracting\ApplySubcontractEvent;
use AppBundle\Service\Subcontracting\EventSignature;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives the events a subcontractor coop sends about our subcontracts.
 *
 * No user is logged in: the body must be signed with the event secret we gave
 * to the subcontractor of the subcontract it names. The event is stored, then
 * applied asynchronously. An event id we already have is answered the same
 * way and not applied again, so the subcontractor can retry safely.
 *
 * @see docs/subcontracting.md
 */
class SubcontractingEventController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    #[Route(path: '/api/subcontracting/events', name: 'api_subcontracting_events', methods: ['POST'])]
    public function receiveAction(Request $request): JsonResponse
    {
        $body = $request->getContent();
        $payload = json_decode($body, true);

        if (!$this->isValidPayload($payload)) {
            return $this->error('Invalid event', Response::HTTP_BAD_REQUEST);
        }

        /** @var ?Subcontract $subcontract */
        $subcontract = $this->entityManager->getRepository(Subcontract::class)->find($payload['subcontract']);
        if (is_null($subcontract)) {
            $this->subcontractingLogger->warning('Event for an unknown subcontract', [
                'subcontract_id' => $payload['subcontract'],
                'event' => $payload['type'],
                'event_id' => $payload['id'],
            ]);

            return $this->error('Unknown subcontract', Response::HTTP_NOT_FOUND);
        }

        $subcontractor = $subcontract->getSubcontractor();
        $logContext = [
            'subcontractor' => $subcontractor->getHost(),
            'subcontract_id' => $subcontract->getId(),
            'event' => $payload['type'],
            'event_id' => $payload['id'],
        ];

        $signature = $request->headers->get(EventSignature::HEADER);
        if (!EventSignature::isValid($body, $subcontractor->getEventSecret(), $signature)) {
            $this->subcontractingLogger->warning('Event with an invalid signature', $logContext);

            return $this->error('Invalid signature', Response::HTTP_UNAUTHORIZED);
        }

        if ($this->isKnown($payload['id'])) {
            $this->subcontractingLogger->info('Event already received', $logContext);

            return new JsonResponse(null, Response::HTTP_ACCEPTED);
        }

        $event = new SubcontractEvent(
            $payload['id'],
            $subcontract,
            $payload['type'],
            new \DateTime($payload['occurredAt']),
            $payload['data'] ?? [],
        );

        try {
            $this->entityManager->persist($event);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // The same event, sent again while we were storing it
            $this->subcontractingLogger->info('Event already received', $logContext);

            return new JsonResponse(null, Response::HTTP_ACCEPTED);
        }

        $this->messageBus->dispatch(new ApplySubcontractEvent($event->getId()));

        $this->subcontractingLogger->info('Event received', $logContext);

        return new JsonResponse(null, Response::HTTP_ACCEPTED);
    }

    private function isValidPayload(mixed $payload): bool
    {
        if (!is_array($payload)) {
            return false;
        }

        foreach (['id', 'type', 'subcontract', 'occurredAt'] as $key) {
            if (!is_string($payload[$key] ?? null)) {
                return false;
            }
        }

        if (!Uuid::isValid($payload['id']) || !Uuid::isValid($payload['subcontract'])) {
            return false;
        }

        if (false === \DateTime::createFromFormat(\DateTimeInterface::ATOM, $payload['occurredAt'])) {
            return false;
        }

        return is_array($payload['data'] ?? []);
    }

    private function isKnown(string $eventId): bool
    {
        return !is_null($this->entityManager->getRepository(SubcontractEvent::class)->find($eventId));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
