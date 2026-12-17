<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Message\Subcontracting\ExpireSubcontract;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\SubcontractHistory;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Takes a subcontract back when the subcontractor hasn't answered in time.
 *
 * The subcontractor also refuses to accept a request after it expires, so a
 * late click on its side can't win. If it accepted before and we missed the
 * event, the withdrawal tells us: the subcontract is accepted, not expired.
 */
#[AsMessageHandler]
class ExpireSubcontractHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubcontractorClient $client,
        private SubcontractHistory $history,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    public function __invoke(ExpireSubcontract $message): void
    {
        /** @var ?Subcontract $subcontract */
        $subcontract = $this->entityManager->getRepository(Subcontract::class)->find($message->getSubcontractId());
        if (is_null($subcontract) || !$subcontract->isPending()) {
            return;
        }

        $logContext = [
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
        ];

        // Never received: nothing to withdraw. If it arrives later, the subcontractor rejects it as expired.
        if ($subcontract->isReceived()) {
            try {
                $this->client->withdraw($subcontract);
            } catch (RequestAlreadyAcceptedException $e) {
                $subcontract->accept(Carbon::now());
                $this->entityManager->flush();

                $this->subcontractingLogger->warning('Subcontract accepted before it expired, we had missed the event', $logContext);

                return;
            }
        }

        $subcontract->expire();
        $this->history->returned($subcontract);
        $this->entityManager->flush();

        $this->subcontractingLogger->info('Subcontract expired, the tasks are back', $logContext);
    }
}
