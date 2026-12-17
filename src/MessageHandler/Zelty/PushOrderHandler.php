<?php

namespace AppBundle\MessageHandler\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\OrderRepository;
use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use AppBundle\Integration\Zelty\ZeltyOrderRejectedException;
use AppBundle\Message\Zelty\PushOrder;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\Order\OrderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;

#[AsMessageHandler(bus: 'command.bus')]
class PushOrderHandler
{
    public function __construct(
        private readonly ZeltyClient $zeltyClient,
        private readonly OrderRepository $orderRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ZeltyDeliveryFeeDish $deliveryFeeDish,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(PushOrder $message): void
    {
        $order = $this->orderRepository->find($message->getOrderId());

        if ($order === null) {
            return;
        }

        $restaurant = $order->getRestaurant();

        // Checked again here: the switch may have been flipped while the message was queued.
        if ($restaurant === null || !$restaurant->isZeltyOrdersEnabled()) {
            return;
        }

        $this->zeltyClient->setRestaurant($restaurant);
        $zeltyOrderId = $this->push($order, $restaurant);
        $total = $order->getItemsTotal() + $order->getAdjustmentsTotal(AdjustmentInterface::DELIVERY_ADJUSTMENT);
        $this->zeltyClient->addTransaction($zeltyOrderId, $total, $restaurant->getZeltyTransactionMethod());

        $order->setZeltyOrderId($zeltyOrderId);
        $this->entityManager->flush();
    }

    /**
     * Pushes the order, recovering once from a delivery fee dish Zelty has lost.
     *
     * The fee dish is created in Zelty and then stored on the restaurant
     * forever; nothing re-checks it, so a dish deleted on the Zelty side turns
     * every order from that shop into a rejected push that no one sees. When
     * that is what happened, make a new dish and push again.
     */
    private function push(OrderInterface $order, LocalBusiness $restaurant): int
    {
        try {
            return $this->zeltyClient->pushToZelty($order);
        } catch (ZeltyOrderRejectedException $e) {
            if (!$e->hasUnknownDish()) {
                throw $e;
            }

            // Zelty does not say which line it choked on, so ask it what it
            // actually holds. If the fee dish is still there, the unknown dish
            // is a real catalog product and replacing the fee dish would not
            // help — leave the rejection to surface as it does today.
            try {
                $feeDishStillThere = $this->deliveryFeeDish->exists($restaurant);
            } catch (HttpClientExceptionInterface $checkFailed) {
                // Could not find out. The rejection is still the real failure
                // here, and the more useful one to report.
                throw $e;
            }

            if ($feeDishStillThere) {
                throw $e;
            }

            $previousDishId = $restaurant->getZeltyDeliveryFeeDishId();
            $this->deliveryFeeDish->create($restaurant);

            // Commit before retrying: a concurrent push, or this message's own
            // Messenger retry, must not create a second dish.
            $this->entityManager->flush();

            $this->logger->warning('Zelty rejected the delivery fee dish; created a replacement and retrying the push', [
                'order_id'      => $order->getId(),
                'restaurant_id' => $restaurant->getId(),
                'previous_id'   => $previousDishId,
                'dish_id'       => $restaurant->getZeltyDeliveryFeeDishId(),
            ]);

            // Exactly once. pushToZelty() re-normalizes from the entity, so the
            // retry carries the new id. If it fails again the exception escapes
            // to Messenger, whose next attempt finds the dish valid and rethrows.
            return $this->zeltyClient->pushToZelty($order);
        }
    }
}
