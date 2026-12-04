<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Enum\SubcontractRequestState;
use AppBundle\Service\Subcontracting\RequestLocker;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The contractor takes a pending request back, usually because one of its
 * dispatchers assigned the delivery. Once accepted, it is too late: the
 * contractor must not assign it, or two couriers would go to the pickup.
 */
class WithdrawSubcontractRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private ItemProvider $provider,
        private AuthorizationCheckerInterface $authorizationChecker,
        private RequestLocker $locker,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): SubcontractRequest
    {
        /** @var ?SubcontractRequest $request */
        $request = $this->provider->provide($operation, $uriVariables, $context);

        if (is_null($request) || !$this->authorizationChecker->isGranted('view', $request)) {
            throw new NotFoundHttpException('Subcontract request not found');
        }

        $alreadyAccepted = in_array($request->getState(), [
            SubcontractRequestState::ACCEPTED,
            SubcontractRequestState::CANCELLED,
            SubcontractRequestState::RELEASED,
        ], true);

        if ($alreadyAccepted) {
            throw new ConflictHttpException(sprintf('Subcontract request #%d is already %s', $request->getId(), $request->getState()->value));
        }

        // Withdrawing a request that was rejected, expired or withdrawn changes nothing
        if (!$request->isPending()) {
            return $request;
        }

        // A dispatcher of ours may be accepting it right now
        $this->locker->whilePending($request, fn(SubcontractRequest $request) => $request->withdraw());

        $this->subcontractingLogger->info('Subcontract request withdrawn', [
            'contractor' => $request->getContractor()->getHost(),
            'remote_id' => $request->getRemoteId(),
        ]);

        return $request;
    }
}
