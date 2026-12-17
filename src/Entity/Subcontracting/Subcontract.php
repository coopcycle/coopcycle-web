<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Gedmo\Timestampable\Traits\Timestampable;
use Ramsey\Uuid\Uuid;

/**
 * One hand-over of tasks to a subcontractor coop.
 *
 * Its id is sent to the subcontractor as the request's remoteId: sending the
 * same subcontract twice is idempotent. While it is not final, its tasks point
 * at it (Task::$subcontract), which is what the dispatch board reads. When the
 * tasks come back to us (rejected, expired, withdrawn, released), that link is
 * cleared and the tasks are unassigned again.
 *
 * @see docs/subcontracting.md
 */
class Subcontract
{
    use Timestampable;

    private string $id;

    private ?Subcontractor $subcontractor = null;

    private ?Delivery $delivery = null;

    /**
     * @var Collection<int,Task>
     */
    private Collection $tasks;

    private SubcontractState $state = SubcontractState::PENDING;

    /**
     * The id of the request on the subcontractor's instance, once it received it.
     */
    private ?int $remoteId = null;

    /**
     * In cents, before tax. Null when the subcontractor prices the delivery.
     */
    private ?int $price = null;

    /**
     * Hosts of the instances the delivery went through, ours included.
     *
     * @var string[]
     */
    private array $chain = [];

    private ?\DateTimeInterface $expiresAt = null;

    private ?\DateTimeInterface $respondedAt = null;

    private ?string $rejectionReason = null;

    private function __construct()
    {
        $this->id = Uuid::uuid4()->toString();
        $this->tasks = new ArrayCollection();
    }

    /**
     * @param Task[] $tasks
     * @param string[] $chain
     */
    public static function create(
        Subcontractor $subcontractor,
        Delivery $delivery,
        array $tasks,
        ?int $price,
        array $chain,
        \DateTimeInterface $expiresAt,
    ): self {
        $subcontract = new self();
        $subcontract->subcontractor = $subcontractor;
        $subcontract->delivery = $delivery;
        $subcontract->price = $price;
        $subcontract->chain = $chain;
        $subcontract->expiresAt = $expiresAt;

        foreach ($tasks as $task) {
            $subcontract->tasks->add($task);
            $task->setSubcontract($subcontract);
        }

        return $subcontract;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubcontractor(): ?Subcontractor
    {
        return $this->subcontractor;
    }

    public function getDelivery(): ?Delivery
    {
        return $this->delivery;
    }

    /**
     * @return Task[]
     */
    /**
     * The delivery as our dispatchers know it: its order number ("16A", the
     * start of the task numbers on the board), or its id when it has no order.
     */
    public function getDeliveryNumber(): string
    {
        return $this->delivery?->getOrder()?->getNumber() ?: sprintf('#%d', $this->delivery?->getId());
    }

    public function getTasks(): array
    {
        return $this->tasks->toArray();
    }

    public function getState(): SubcontractState
    {
        return $this->state;
    }

    public function isPending(): bool
    {
        return SubcontractState::PENDING === $this->state;
    }

    public function isAccepted(): bool
    {
        return SubcontractState::ACCEPTED === $this->state;
    }

    public function getRemoteId(): ?int
    {
        return $this->remoteId;
    }

    /**
     * Whether the subcontractor has received the request.
     */
    public function isReceived(): bool
    {
        return !is_null($this->remoteId);
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    /**
     * @return string[]
     */
    public function getChain(): array
    {
        return $this->chain;
    }

    public function getExpiresAt(): ?\DateTimeInterface
    {
        return $this->expiresAt;
    }

    public function isExpired(\DateTimeInterface $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function getRespondedAt(): ?\DateTimeInterface
    {
        return $this->respondedAt;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function received(int $remoteId): void
    {
        $this->remoteId = $remoteId;
    }

    public function accept(\DateTimeInterface $at): void
    {
        $this->assertPending();

        $this->state = SubcontractState::ACCEPTED;
        $this->respondedAt = $at;
    }

    public function reject(string $reason, \DateTimeInterface $at): void
    {
        $this->assertPending();

        $this->state = SubcontractState::REJECTED;
        $this->rejectionReason = $reason;
        $this->respondedAt = $at;
        $this->giveTasksBack();
    }

    public function expire(): void
    {
        $this->assertPending();

        $this->state = SubcontractState::EXPIRED;
        $this->giveTasksBack();
    }

    /**
     * The subcontractor refused our call, so it never got the request: no
     * point waiting for its answer until it expires.
     */
    public function unreachable(string $reason): void
    {
        $this->assertPending();

        $this->state = SubcontractState::UNREACHABLE;
        $this->rejectionReason = $reason;
        $this->giveTasksBack();
    }

    public function withdraw(): void
    {
        $this->assertPending();

        $this->state = SubcontractState::WITHDRAWN;
        $this->giveTasksBack();
    }

    /**
     * The subcontractor gave the delivery back before pickup.
     */
    public function release(string $reason): void
    {
        $this->assertAccepted();

        $this->state = SubcontractState::RELEASED;
        $this->rejectionReason = $reason;
        $this->giveTasksBack();
    }

    /**
     * We cancelled the delivery before the subcontractor picked it up.
     *
     * The cancelled tasks keep pointing at the subcontract. When only some of
     * them are cancelled, the others come back to us: the subcontractor does
     * all of a delivery or nothing.
     */
    /**
     * The tasks to cancel along with the given ones: a subcontractor only stops
     * a delivery as a whole, so the tasks we handed over together are cancelled
     * together, like cancelling the delivery.
     *
     * @param Task[] $tasks
     *
     * @return Task[] the given tasks, then the other tasks of their live subcontracts still to do
     */
    public static function withTasksHandedOverTogether(array $tasks): array
    {
        $all = array_values($tasks);

        foreach ($tasks as $task) {
            $subcontract = $task->getSubcontract();
            if (is_null($subcontract) || $subcontract->getState()->isFinal()) {
                continue;
            }

            foreach ($subcontract->getTasks() as $other) {
                // A task that already happened stays as it is: the subcontractor refuses once picked up
                $pending = in_array($other->getStatus(), [Task::STATUS_TODO, Task::STATUS_DOING], true);
                if ($pending && !in_array($other, $all, true)) {
                    $all[] = $other;
                }
            }
        }

        return $all;
    }

    public function cancel(Task ...$cancelled): void
    {
        $this->assertAccepted();

        $this->state = SubcontractState::CANCELLED;

        foreach ($this->tasks as $task) {
            if ($task->getSubcontract() === $this && !in_array($task, $cancelled, true)) {
                $task->setSubcontract(null);
            }
        }
    }

    /**
     * Every task we handed over is done. The tasks keep pointing at the
     * subcontract: they were done by the subcontractor.
     */
    public function complete(): void
    {
        $this->assertAccepted();

        $this->state = SubcontractState::COMPLETED;
    }

    /**
     * A task failed at the subcontractor's. This is final: we retry with a new delivery.
     */
    public function fail(): void
    {
        $this->assertAccepted();

        $this->state = SubcontractState::FAILED;
    }

    /**
     * Whether every task we handed over is done.
     */
    public function isDone(): bool
    {
        foreach ($this->tasks as $task) {
            if (!$task->isDone()) {
                return false;
            }
        }

        return true;
    }

    private function giveTasksBack(): void
    {
        foreach ($this->tasks as $task) {
            if ($task->getSubcontract() === $this) {
                $task->setSubcontract(null);
            }
        }
    }

    private function assertAccepted(): void
    {
        if (!$this->isAccepted()) {
            throw new \LogicException(sprintf('Subcontract %s is %s, not accepted', $this->id, $this->state->value));
        }
    }

    private function assertPending(): void
    {
        if (!$this->isPending()) {
            throw new \LogicException(sprintf('Subcontract %s is %s, not pending', $this->id, $this->state->value));
        }
    }
}
