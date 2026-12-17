<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Changes a request with its row locked.
 *
 * Accepting, rejecting and withdrawing can happen at the same time: two
 * dispatchers clicking, or the contractor withdrawing while one of ours
 * accepts. Only the first one wins, the others get a 409, so a delivery is
 * never created twice nor done by two coops. Likewise, the contractor
 * cancelling and one of our dispatchers giving the delivery back.
 */
class RequestLocker
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param callable(SubcontractRequest):mixed $change
     *
     * @throws ConflictHttpException when the request is no longer pending
     */
    public function whilePending(SubcontractRequest $request, callable $change): void
    {
        $this->locked($request, function (SubcontractRequest $request) use ($change): void {
            if (!$request->isPending()) {
                throw new ConflictHttpException(sprintf('Subcontract request #%d is already %s', $request->getId(), $request->getState()->value));
            }

            $change($request);
        });
    }

    /**
     * @param callable(SubcontractRequest):mixed $change
     *
     * @throws ConflictHttpException when the request is not accepted, or already picked up
     */
    public function whileAccepted(SubcontractRequest $request, callable $change): void
    {
        $this->locked($request, function (SubcontractRequest $request) use ($change): void {
            // A courier may have just picked it up
            foreach ($request->getDelivery()?->getTasks() ?? [] as $task) {
                $this->entityManager->refresh($task);
            }

            if (!$request->isAccepted()) {
                throw new ConflictHttpException(sprintf('Subcontract request #%d is %s, not accepted', $request->getId(), $request->getState()->value));
            }

            if ($request->isPickedUp()) {
                throw new ConflictHttpException(sprintf('Subcontract request #%d is already picked up', $request->getId()));
            }

            $change($request);
        });
    }

    /**
     * @param callable(SubcontractRequest):void $change
     */
    private function locked(SubcontractRequest $request, callable $change): void
    {
        // Not wrapInTransaction(): it closes the entity manager on any exception, a 409 included
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->refresh($request, LockMode::PESSIMISTIC_WRITE);

            $change($request);

            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }
}
