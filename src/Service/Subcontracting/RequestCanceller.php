<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Service\TaskManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Stops a delivery we do for a contractor, before one of our couriers picks
 * it up: the contractor cancels it, or one of our dispatchers gives it back.
 * Our tasks are cancelled either way.
 *
 * When we handed the delivery to a subcontractor ourselves, cancelling our
 * tasks stops it first, see SubcontractCancellationSubscriber: we answer once
 * it has, and its refusal (picked up, unreachable) is ours.
 *
 * Cancelling those tasks any other way is refused, see ContractorTaskGuard.
 *
 * @see docs/subcontracting.md
 */
class RequestCanceller
{
    public function __construct(
        private RequestLocker $locker,
        private TaskManager $taskManager,
        private ContractorNotifier $notifier,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @throws ConflictHttpException when the request is not accepted, or already picked up
     */
    public function cancel(SubcontractRequest $request): void
    {
        $this->whileAccepted($request, function (SubcontractRequest $request): void {
            $request->cancel();
            $this->cancelTasks($request);
        });

        // The contractor knows from our answer, unless its own change was rolled back after we cancelled
        $this->notifier->requestCancelled($request);

        $this->subcontractingLogger->info('Subcontract request cancelled by the contractor', $this->getLogContext($request));
    }

    /**
     * @throws ConflictHttpException when the request is not accepted, or already picked up
     */
    public function release(SubcontractRequest $request, string $reason): void
    {
        $this->whileAccepted($request, function (SubcontractRequest $request) use ($reason): void {
            $request->release($reason);
            $this->cancelTasks($request);
        });

        $this->notifier->requestReleased($request);

        $this->subcontractingLogger->info('Subcontract request given back to the contractor', $this->getLogContext($request));
    }

    /**
     * Cancelling the last task cancels the order, through a Messenger handler:
     * our subcontractor's refusal then comes wrapped, and must stay a 409.
     *
     * @param callable(SubcontractRequest):void $change
     *
     * @throws ConflictHttpException
     */
    private function whileAccepted(SubcontractRequest $request, callable $change): void
    {
        try {
            $this->locker->whileAccepted($request, $change);
        } catch (\Throwable $e) {
            for ($cause = $e; null !== $cause; $cause = $cause->getPrevious()) {
                if ($cause instanceof ConflictHttpException) {
                    throw $cause;
                }
            }

            throw $e;
        }
    }

    private function cancelTasks(SubcontractRequest $request): void
    {
        $tasks = array_filter(
            $request->getDelivery()->getTasks(),
            fn(Task $task) => !in_array($task->getStatus(), [Task::STATUS_DONE, Task::STATUS_FAILED, Task::STATUS_CANCELLED], true)
        );

        if (!empty($tasks)) {
            $this->taskManager->cancelTasks(array_values($tasks));
        }
    }

    private function getLogContext(SubcontractRequest $request): array
    {
        return [
            'contractor' => $request->getContractor()->getHost(),
            'remote_id' => $request->getRemoteId(),
            'delivery_id' => $request->getDelivery()?->getId(),
        ];
    }
}
