<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Enum\SubcontractRequestState;
use AppBundle\Service\Subcontracting\RequestCanceller;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The contractor cancels a delivery we accepted, before we pick it up.
 * 409 once picked up, or when the request is not accepted.
 */
class CancelSubcontractRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private ItemProvider $provider,
        private AuthorizationCheckerInterface $authorizationChecker,
        private RequestCanceller $canceller,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): SubcontractRequest
    {
        /** @var ?SubcontractRequest $request */
        $request = $this->provider->provide($operation, $uriVariables, $context);

        if (is_null($request) || !$this->authorizationChecker->isGranted('view', $request)) {
            throw new NotFoundHttpException('Subcontract request not found');
        }

        // The contractor retried a cancel that went through
        if (SubcontractRequestState::CANCELLED === $request->getState()) {
            return $request;
        }

        $this->canceller->cancel($request);

        return $request;
    }
}
