<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Message\Subcontracting\ContractorEvent;
use AppBundle\Service\Subcontracting\TaskImageLinks;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Posts an event to the contractor coop, signed with the secret it gave us.
 *
 * The signature is computed like our webhooks' (X-CoopCycle-Signature, base64
 * of the HMAC-SHA256 of the body), over the exact bytes we send.
 * A failed call throws, so Messenger retries it with the same event id.
 */
#[AsMessageHandler]
class SendContractorEvent
{
    public const SIGNATURE_HEADER = 'X-CoopCycle-Signature';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private HttpClientInterface $client,
        private TaskImageLinks $taskImageLinks,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    public function __invoke(ContractorEvent $event): void
    {
        /** @var ?SubcontractRequest $request */
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->find($event->getRequestId());
        if (is_null($request)) {
            $this->subcontractingLogger->warning('Subcontract request not found, event not sent', [
                'request_id' => $event->getRequestId(),
                'event' => $event->getType(),
            ]);

            return;
        }

        $contractor = $request->getContractor();
        $logContext = [
            'contractor' => $contractor->getHost(),
            'remote_id' => $request->getRemoteId(),
            'event' => $event->getType(),
            'event_id' => $event->getId(),
        ];

        $body = json_encode($this->getPayload($event, $request), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        try {
            $response = $this->client->request('POST', $contractor->getEventsUrl(), [
                'headers' => [
                    'Content-Type' => 'application/json',
                    self::SIGNATURE_HEADER => self::sign($body, $contractor->getEventSecret()),
                ],
                'body' => $body,
                'timeout' => 10,
            ]);

            // Throws on 3xx, 4xx and 5xx
            $response->getContent();
        } catch (ExceptionInterface $e) {
            $this->subcontractingLogger->error(
                sprintf('Could not send event to the contractor: %s', $e->getMessage()),
                $logContext
            );

            throw $e;
        }

        $this->subcontractingLogger->info('Event sent to the contractor', $logContext);
    }

    public static function sign(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    private function getPayload(ContractorEvent $event, SubcontractRequest $request): array
    {
        return [
            'id' => $event->getId(),
            'type' => $event->getType(),
            'subcontract' => $request->getRemoteId(),
            'occurredAt' => $event->getOccurredAt(),
            'data' => array_merge($event->getData(), $this->getImages($event)),
        ];
    }

    private function getImages(ContractorEvent $event): array
    {
        if (is_null($event->getTaskId())) {
            return [];
        }

        /** @var ?Task $task */
        $task = $this->entityManager->getRepository(Task::class)->find($event->getTaskId());
        if (is_null($task)) {
            return ['images' => []];
        }

        return ['images' => $this->taskImageLinks->forTask($task, Carbon::now())];
    }
}
