<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\RejectSubcontractRequestInput;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use AppBundle\Service\Subcontracting\RequestLocker;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RejectSubcontractRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private ItemProvider $provider,
        private RequestLocker $locker,
        private ContractorNotifier $notifier,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @param RejectSubcontractRequestInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): SubcontractRequest
    {
        /** @var ?SubcontractRequest $request */
        $request = $this->provider->provide($operation, $uriVariables, $context);

        if (is_null($request)) {
            throw new NotFoundHttpException('Subcontract request not found');
        }

        $this->locker->whilePending($request, fn(SubcontractRequest $request) => $request->reject($data->reason));

        $this->notifier->requestRejected($request);

        $this->subcontractingLogger->info('Subcontract request rejected by a dispatcher', [
            'contractor' => $request->getContractor()->getHost(),
            'remote_id' => $request->getRemoteId(),
        ]);

        return $request;
    }
}
