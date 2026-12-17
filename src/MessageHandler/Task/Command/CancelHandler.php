<?php

namespace AppBundle\MessageHandler\Task\Command;

use AppBundle\Domain\Task\Event;
use AppBundle\Domain\Task\Event\TaskUpdated;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use AppBundle\Message\Order\ProcessOrderAfterTaskCancellation;
use AppBundle\Message\Task\Command\Cancel as CommandCancel;
use AppBundle\Service\OrderManager;
use AppBundle\Sylius\Order\OrderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

#[AsMessageHandler(bus: 'command.bus')]
class CancelHandler
{
    public function __construct(
        private readonly MessageBusInterface $eventBus,
        private readonly OrderManager $orderManager,
        private readonly LoggerInterface $logger,
    )
    {}

    public function __invoke(CommandCancel $command)
    {
        // TODO Reorder linked tasks?

        $tasks = Subcontract::withTasksHandedOverTogether($command->getTasks());

        foreach ($tasks as $task) {
            $event = new Event\TaskCancelled($task);
            $this->eventBus->dispatch(
                (new Envelope($event))->with(new DispatchAfterCurrentBusStamp())
            );

            $task->setStatus(Task::STATUS_CANCELLED);
        }

        $this->handleStateChangesForTasks($tasks, $command->shouldRecalculatePrice());
    }

    /**
     * @param Task[] $cancelledTasks
     */
    private function handleStateChangesForTasks(array $cancelledTasks, bool $recalculatePrice): void
    {
        // Track orders that need processing to avoid processing the same order multiple times
        $ordersToProcess = [];
        // When several tasks of the same delivery are cancelled at once,
        // the order state only changes once the command is handled
        $cancelledOrders = [];

        foreach ($cancelledTasks as $cancelledTask) {

            $delivery = $cancelledTask->getDelivery();
            if (null === $delivery) {
                continue;
            }

            $order = $delivery->getOrder();
            if (null === $order) {
                continue;
            }

            if (isset($cancelledOrders[$order->getId()])) {
                continue;
            }

            // if all tasks of a delivery are cancelled, cancel the linked order
            $tasks = $delivery->getTasks();
            $cancelOrder = true;
            foreach ($tasks as $task) {
                if ($task->getId() !== $cancelledTask->getId() && $task->getStatus() !== Task::STATUS_CANCELLED) {
                    $cancelOrder = false;
                    break;
                }
            }

            // do not cancel order if order is "refused"
            if ($cancelOrder && $order->getState() !== OrderInterface::STATE_CANCELLED && $order->getState() !== OrderInterface::STATE_REFUSED) {
                $this->eventBus->dispatch(new TaskUpdated($cancelledTask));
                $this->orderManager->cancel($order, 'All tasks were cancelled');
                $cancelledOrders[$order->getId()] = true;
            } elseif (!$cancelOrder && $order->getState() !== OrderInterface::STATE_CANCELLED && $order->getState() !== OrderInterface::STATE_REFUSED) {
                // For non-cancelled orders with cancelled tasks, mark for processing
                $ordersToProcess[$order->getId()] = $order;
            }
        }

        // Process all affected orders (outside the loop to avoid recalculating price of the same order multiple times)
        foreach ($ordersToProcess as $data) {
            $this->processOrderIfNeeded($data, $recalculatePrice);
        }
    }

    private function processOrderIfNeeded(OrderInterface $order, bool $recalculatePrice): void
    {
        if ($order->isFoodtech()) {
            // It's not possible to cancel tasks for foodtech orders only an entire order can be cancelled
            // so the logic that follows does not apply
            $this->logger->info('Skipping processing for foodtech order', ['order' => $order->getId()]);
            return;
        }

        $this->eventBus->dispatch(new ProcessOrderAfterTaskCancellation($order, $recalculatePrice));
    }
}
