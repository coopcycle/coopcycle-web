<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontract;
use Psr\Log\LoggerInterface;

/**
 * Applies what the subcontractor tells us about a request to our subcontract.
 *
 * Only a pending subcontract changes: once it is final on our side, or
 * accepted, what comes later is about the tasks, not the request.
 */
class SubcontractUpdater
{
    public function __construct(
        private SubcontractHistory $history,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @param array $request the request as the subcontractor returns it: id, state, rejectionReason
     */
    public function apply(Subcontract $subcontract, array $request, \DateTimeInterface $now): void
    {
        if (!$subcontract->isReceived()) {
            $subcontract->received($request['id']);
        }

        if (!$subcontract->isPending()) {
            return;
        }

        match ($request['state']) {
            'accepted' => $subcontract->accept($now),
            'rejected' => $subcontract->reject($request['rejectionReason'] ?? '', $now),
            'expired' => $subcontract->expire(),
            'withdrawn' => $subcontract->withdraw(),
            default => null,
        };

        if (!$subcontract->isPending() && !$subcontract->isAccepted()) {
            $this->history->returned($subcontract);
        }

        $this->subcontractingLogger->info(sprintf('Subcontract is %s', $subcontract->getState()->value), [
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
            'remote_id' => $subcontract->getRemoteId(),
        ]);
    }
}
