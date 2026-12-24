<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use AppBundle\Integration\Rdc\RdcServiceIds;
use AppBundle\Service\Subcontracting\Exception\DeliveryNotRetryableException;
use AppBundle\Service\TaskManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Does again, with a new delivery, one that failed at a subcontractor's.
 *
 * For the client it is still the same delivery: the new one takes over its RDC
 * service, its EDI shipment and the labels already on the parcels.
 *
 * @see docs/subcontracting.md
 */
class DeliveryRetrier
{
    /**
     * On the failed delivery, and on its tasks that are done again, the id of
     * the delivery that does. The last one: its dropoffs can fail one by one.
     */
    public const RETRIED_AS_METADATA = 'retried_as';

    /**
     * On the new delivery, the id of the failed one
     */
    public const RETRY_OF_METADATA = 'retry_of';

    /**
     * What a transporter import wrote on the tasks
     */
    private const TRANSPORTER_METADATA = ['imported_from', 'barcode', 'transporter_packages'];

    public function __construct(
        private TaskManager $taskManager,
        private RequestPayloadBuilder $requestPayloadBuilder,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @throws DeliveryNotRetryableException
     */
    public function assertRetryable(Delivery $delivery): void
    {
        $tasks = $delivery->getTasks();

        // The contractor coop knows it failed: it decides what to do next
        foreach ($tasks as $task) {
            if (isset($task->getMetadata()[SubcontractRequest::TASK_REF_METADATA])) {
                throw new DeliveryNotRetryableException('done_for_contractor');
            }
        }

        foreach ($tasks as $task) {
            if ($this->isLeftToRetry($task) && SubcontractState::FAILED === $task->getSubcontract()?->getState()) {
                return;
            }
        }

        throw new DeliveryNotRetryableException(is_null(self::getRetryId($delivery)) ? 'not_failed' : 'already_retried');
    }

    /**
     * The delivery to start from: what is left to do of the failed one, at the
     * same hours of the first day they are not over.
     *
     * @throws DeliveryNotRetryableException
     */
    public function createDraft(Delivery $failed, \DateTimeInterface $now): Delivery
    {
        $this->assertRetryable($failed);

        $tasks = array_map(fn(Task $task): Task => $task->duplicate(), $this->getTasksToRetry($failed));

        $days = 0;
        foreach ($tasks as $task) {
            while (\DateTimeImmutable::createFromInterface($task->getDoneBefore())->modify(sprintf('+%d days', $days)) <= $now) {
                $days++;
            }
        }

        foreach ($tasks as $task) {
            if (!is_null($task->getDoneAfter())) {
                $task->setDoneAfter((clone $task->getDoneAfter())->modify(sprintf('+%d days', $days)));
            }
            $task->setDoneBefore((clone $task->getDoneBefore())->modify(sprintf('+%d days', $days)));
        }

        $draft = Delivery::createWithTasks(...$tasks);
        $draft->setStore($failed->getStore());

        return $draft;
    }

    /**
     * Before the new delivery is saved, so that it is never sent, nor
     * reported, without what the client knows it by.
     *
     * @throws DeliveryNotRetryableException
     */
    public function takeOver(Delivery $failed, Delivery $retry): void
    {
        $this->assertRetryable($failed);

        if ($failed->getStore() !== $retry->getStore()) {
            throw new DeliveryNotRetryableException('other_store');
        }

        $retry->setMetadata(self::RETRY_OF_METADATA, $failed->getId());

        if (empty($retry->getExternalReference()) && !empty($failed->getExternalReference())) {
            $retry->setExternalReference($failed->getExternalReference());
        }

        $rdc = $failed->getMetadata()['rdc'] ?? null;
        if (!is_null($rdc)) {
            $retry->setMetadata('rdc', array_merge($rdc, [
                'service_id' => RdcServiceIds::getServiceId($failed),
                'activity_id' => RdcServiceIds::getActivityId($failed),
            ]));
        }

        // The dispatcher may have changed the address, so by type and order
        $failedTasks = $this->getTasksToRetry($failed);
        foreach ([Task::TYPE_PICKUP, Task::TYPE_DROPOFF] as $type) {
            $isOfType = fn(Task $task): bool => $type === $task->getType();
            $from = array_values(array_filter($failedTasks, $isOfType));
            $to = array_values(array_filter($retry->getTasks(), $isOfType));

            foreach (array_slice($to, 0, count($from)) as $index => $task) {
                $this->takeOverTask($from[$index], $task);
            }
        }
    }

    /**
     * Once the new delivery is saved: the failed one has nothing left to do.
     */
    public function close(Delivery $failed, Delivery $retry): void
    {
        $retried = array_values(array_filter($this->getTasksToRetry($failed), fn(Task $task): bool => !$task->isDone()));

        // First: its cancelled tasks must not cancel the RDC service
        $failed->setMetadata(self::RETRIED_AS_METADATA, $retry->getId());
        foreach ($retried as $task) {
            $task->setMetadata(self::RETRIED_AS_METADATA, $retry->getId());
        }
        $this->entityManager->flush();

        // After a failed pickup, its dropoffs are done by the new delivery
        $left = array_values(array_filter($retried, fn(Task $task): bool => !$task->isFailed() && !$task->isCancelled()));

        if (!empty($left)) {
            $this->taskManager->cancelTasks($left);
            $this->entityManager->flush();
        }

        $this->subcontractingLogger->info('Failed delivery done again', [
            'delivery_id' => $failed->getId(),
            'retry_id' => $retry->getId(),
            'cancelled_tasks' => count($left),
        ]);
    }

    /**
     * Whether it does again a delivery that failed at a subcontractor's
     */
    public static function isRetry(Delivery $delivery): bool
    {
        return isset($delivery->getMetadata()[self::RETRY_OF_METADATA]);
    }

    /**
     * The id of the last delivery doing this one again, if any
     */
    public static function getRetryId(Delivery $delivery): ?int
    {
        return $delivery->getMetadata()[self::RETRIED_AS_METADATA] ?? null;
    }

    /**
     * The pickup, and the dropoffs that failed. When the pickup did, nothing
     * was collected: all the dropoffs. Otherwise the subcontractor still has
     * the other dropoffs to do.
     *
     * @return Task[]
     */
    private function getTasksToRetry(Delivery $delivery): array
    {
        $pickups = array_filter($delivery->getTasks(), fn(Task $task): bool => $task->isPickup());
        $dropoffs = array_filter($delivery->getTasks(), fn(Task $task): bool => $task->isDropoff());

        if (empty(array_filter($pickups, $this->isLeftToRetry(...)))) {
            return array_values([...$pickups, ...array_filter($dropoffs, $this->isLeftToRetry(...))]);
        }

        // All cancelled: because of the pickup, not one by one before it
        $left = array_filter($dropoffs, fn(Task $task): bool => !$task->isDone() && !$task->isCancelled());

        return array_values([...$pickups, ...($left ?: $dropoffs)]);
    }

    private function isLeftToRetry(Task $task): bool
    {
        return $task->isFailed() && !isset($task->getMetadata()[self::RETRIED_AS_METADATA]);
    }

    private function takeOverTask(Task $failed, Task $task): void
    {
        $metadata = $failed->getMetadata();
        foreach (self::TRANSPORTER_METADATA as $key) {
            if (isset($metadata[$key])) {
                $task->setMetadata($key, $metadata[$key]);
            }
        }

        // The parcels still have these labels: scanning them must find this task
        $task->setMetadata(SubcontractRequest::TASK_BARCODES_METADATA, $this->requestPayloadBuilder->getBarcodes($failed));

        $importMessage = $failed->getImportMessage();
        if (!is_null($importMessage)) {
            $task->addEdifactMessage($importMessage);
        }
    }
}
