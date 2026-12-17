<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Enum\SubcontractRequestState;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use AppBundle\Service\Subcontracting\RequestAccepter;
use AppBundle\Service\Subcontracting\RequestLocker;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A dispatcher accepts a request. When it has expired in the meantime, it is
 * marked so and returned as is: the contractor has taken the delivery back.
 */
class AcceptSubcontractRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private ItemProvider $provider,
        private RequestLocker $locker,
        private RequestAccepter $accepter,
        private ContractorNotifier $notifier,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): SubcontractRequest
    {
        /** @var ?SubcontractRequest $request */
        $request = $this->provider->provide($operation, $uriVariables, $context);

        if (is_null($request)) {
            throw new NotFoundHttpException('Subcontract request not found');
        }

        $this->locker->whilePending($request, fn(SubcontractRequest $request) => $this->accepter->accept($request, Carbon::now()));

        // Expired in the meantime: the contractor already took the delivery back
        if (SubcontractRequestState::ACCEPTED === $request->getState()) {
            $this->notifier->requestAccepted($request);
        }

        return $request;
    }
}
