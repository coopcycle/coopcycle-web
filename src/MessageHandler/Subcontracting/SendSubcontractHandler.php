<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Message\Subcontracting\SendSubcontract;
use AppBundle\Message\Subcontracting\SubcontractReturned;
use AppBundle\Service\LiveUpdates;
use AppBundle\Service\Subcontracting\SubcontractHistory;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use AppBundle\Service\Subcontracting\SubcontractUpdater;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sends a subcontract and applies the subcontractor's answer: it may already
 * be accepted or rejected, when the subcontractor decided on arrival.
 *
 * A failed call throws, so Messenger sends it again, with the same remoteId:
 * the subcontractor may be down for a moment, or may even have the request
 * already. A refusal (4xx: wrong or revoked credentials, bad request) is not
 * retried: the subcontractor never got the request, so the tasks come back
 * to us at once rather than when it expires.
 */
#[AsMessageHandler]
class SendSubcontractHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubcontractorClient $client,
        private RequestPayloadBuilder $payloadBuilder,
        private SubcontractUpdater $updater,
        private LoggerInterface $subcontractingLogger,
        private LiveUpdates $liveUpdates,
        private SubcontractHistory $history,
    ) {
    }

    public function __invoke(SendSubcontract $message): void
    {
        /** @var ?Subcontract $subcontract */
        $subcontract = $this->entityManager->getRepository(Subcontract::class)->find($message->getSubcontractId());
        if (is_null($subcontract)) {
            return;
        }

        // Expired while we were retrying: never send it after we took it back
        if (!$subcontract->isPending()) {
            $this->subcontractingLogger->info(sprintf('Subcontract is %s, not sent', $subcontract->getState()->value), [
                'subcontractor' => $subcontract->getSubcontractor()->getHost(),
                'subcontract_id' => $subcontract->getId(),
            ]);

            return;
        }

        try {
            $request = $this->client->send($subcontract->getSubcontractor(), $this->payloadBuilder->build($subcontract));
        } catch (ClientException $e) {
            $this->unreachable($subcontract, $e);

            return;
        }

        $this->updater->apply($subcontract, $request, Carbon::now());

        $this->entityManager->flush();
    }

    private function unreachable(Subcontract $subcontract, ClientException $e): void
    {
        $status = $e->getResponse()->getStatusCode();

        $subcontract->unreachable(sprintf('HTTP %d', $status));
        $this->liveUpdates->toDispatchers(new SubcontractReturned($subcontract));
        $this->history->returned($subcontract);
        $this->entityManager->flush();

        $this->subcontractingLogger->warning('Subcontractor refused the request, the tasks are back', [
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
            'status' => $status,
        ]);
    }
}
