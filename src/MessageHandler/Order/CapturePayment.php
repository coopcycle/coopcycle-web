<?php

namespace AppBundle\MessageHandler\Order;

use AppBundle\Domain\Order\Event;
use AppBundle\Domain\Order\Event\OrderCancelled;
use AppBundle\Domain\Order\Event\OrderFulfilled;
use AppBundle\Payment\Gateway;
use AppBundle\Sylius\Order\OrderInterface;
use Psr\Log\LoggerInterface;
use SM\Factory\FactoryInterface as StateMachineFactoryInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\PaymentTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Webmozart\Assert\Assert;

#[AsMessageHandler()]
class CapturePayment
{
    private $gateway;
    private $logger;

    public function __construct(
        Gateway $gateway,
        private readonly StateMachineFactoryInterface $stateMachineFactory,
        LoggerInterface $logger)
    {
        $this->gateway = $gateway;
        $this->logger = $logger;
    }

    public function __invoke(OrderFulfilled|OrderCancelled $event)
    {
        Assert::isInstanceOfAny($event, [
            Event\OrderFulfilled::class,
            Event\OrderCancelled::class,
        ]);

        if ($event instanceof Event\OrderCancelled) {
            if ($event->getReason() !== OrderInterface::CANCEL_REASON_NO_SHOW) {
                return;
            }
        }

        $order = $event->getOrder();

        $authorizedOnlinePayments = $order->getPayments()->filter(function (PaymentInterface $payment): bool {
            return $payment->getState() === PaymentInterface::STATE_AUTHORIZED
                && !$payment->isCashOnDelivery();
        });

        if (count($authorizedOnlinePayments) === 0) {
            return;
        }

        foreach ($authorizedOnlinePayments as $payment) {
            try {
                $this->gateway->capture($payment);
            } catch (\Exception $e) {
                // We asked the gateway for money and did not get it. The
                // order has been fulfilled by then, so there is nothing to
                // undo -- but the payment must not go on to be completed:
                // UpdateState completes every payment it can on the same
                // event, and a payment that says "completed" with nothing
                // behind it hides the loss until someone reconciles the
                // gateway's account by hand.
                $this->logger->error(
                    sprintf('Order #%d | CapturePayment | capture of payment #%s failed: %s',
                        $order->getId(), $payment->getId(), $e->getMessage()),
                    ['exception' => $e]
                );

                $payment->setLastError($e->getMessage());

                $stateMachine = $this->stateMachineFactory->get($payment, PaymentTransitions::GRAPH);
                if ($stateMachine->can(PaymentTransitions::TRANSITION_FAIL)) {
                    $stateMachine->apply(PaymentTransitions::TRANSITION_FAIL);
                }
            }
        }
    }
}
