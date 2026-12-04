<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Api\Dto\SubcontractRequestInput;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Sylius\Component\Currency\Context\CurrencyContextInterface;

/**
 * Receives a delivery from a contractor coop.
 *
 * A request we can't take is rejected right away (contractor disabled, loop,
 * other currency, already expired, closed day). Otherwise it is accepted
 * automatically when an acceptance rule matches, and waits for a dispatcher
 * when none does.
 *
 * @see docs/subcontracting.md
 */
class RequestReceiver
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RequestTaskFactory $taskFactory,
        private RequestAccepter $accepter,
        private CurrencyContextInterface $currencyContext,
        private LoggerInterface $subcontractingLogger,
        private string $instanceHost,
    ) {
    }

    /**
     * Idempotent: receiving the same remoteId again returns the request we already have.
     */
    public function receive(Contractor $contractor, SubcontractRequestInput $input, \DateTimeInterface $now): SubcontractRequest
    {
        /** @var ?SubcontractRequest $existing */
        $existing = $this->entityManager->getRepository(SubcontractRequest::class)
            ->findOneBy(['contractor' => $contractor, 'remoteId' => $input->remoteId]);

        if (!is_null($existing)) {
            $this->subcontractingLogger->info('Subcontract request received again', $this->getLogContext($existing));

            return $existing;
        }

        $request = SubcontractRequest::create(
            $contractor,
            $input->remoteId,
            $input->toPayload(),
            $input->price,
            $input->chain,
            $input->expiresAt,
        );
        $this->entityManager->persist($request);

        $this->subcontractingLogger->info('Subcontract request received', $this->getLogContext($request));

        $this->decide($request, $input, $now);

        // A concurrent call with the same remoteId fails on the unique constraint,
        // and the contractor's retry gets the request saved here.
        $this->entityManager->flush();

        return $request;
    }

    private function decide(SubcontractRequest $request, SubcontractRequestInput $input, \DateTimeInterface $now): void
    {
        $tasks = $this->taskFactory->createTasks($request);

        $rejectionReason = $this->getRejectionReason($request, $input, $tasks, $now);
        if (!is_null($rejectionReason)) {
            $request->reject($rejectionReason);

            $this->subcontractingLogger->info(
                sprintf('Subcontract request rejected: %s', $rejectionReason),
                $this->getLogContext($request)
            );

            return;
        }

        $dropoffs = array_filter($tasks, fn(Task $task) => $task->isDropoff());
        if ($request->getContractor()->acceptsAutomatically(...$dropoffs)) {
            $this->accepter->accept($request, $now);

            return;
        }

        $this->subcontractingLogger->info('Subcontract request waiting for a dispatcher', $this->getLogContext($request));
    }

    /**
     * @param Task[] $tasks
     */
    private function getRejectionReason(SubcontractRequest $request, SubcontractRequestInput $input, array $tasks, \DateTimeInterface $now): ?string
    {
        $contractor = $request->getContractor();

        return match (true) {
            !$contractor->isEnabled() => SubcontractRequest::REJECTION_DISABLED,
            in_array($this->instanceHost, $request->getChain(), true) => SubcontractRequest::REJECTION_LOOP,
            $input->currency !== $this->currencyContext->getCurrencyCode() => SubcontractRequest::REJECTION_CURRENCY_MISMATCH,
            $request->isExpired($now) => SubcontractRequest::REJECTION_EXPIRED,
            $contractor->isClosedFor(...$tasks) => SubcontractRequest::REJECTION_CLOSED,
            default => null,
        };
    }

    private function getLogContext(SubcontractRequest $request): array
    {
        return [
            'contractor' => $request->getContractor()->getHost(),
            'remote_id' => $request->getRemoteId(),
            'state' => $request->getState()->value,
        ];
    }
}
