<?php

namespace AppBundle\Payment\Gateway;

use AppBundle\Entity\Refund;
use AppBundle\Payment\GatewayInterface;
use AppBundle\Service\PaygreenManager;
use Sylius\Component\Payment\Model\PaymentInterface;

class Paygreen implements GatewayInterface
{
    public function __construct(private PaygreenManager $paygreenManager)
    {}

    public function authorize(PaymentInterface $payment, array $context = [])
    {
        // The token comes straight from the payment form. Without this it can
        // name *any* Payment Order -- one created for an earlier order of the
        // customer's, say -- and the block below would then replace this
        // order's payments with that one's.
        if (empty($context['token']) || $context['token'] !== $payment->getPaygreenPaymentOrderId()) {
            throw new \Exception('Payment Order mismatch');
        }

        // With Paygreen, the payment has already been authorized client-side
        // We double-check the status of the payment
        if (!$po = $this->paygreenManager->getPaymentOrder($context['token'])) {
            throw new \Exception(sprintf('Payment Order "%s" not found', $context['token']));
        }

        if ($po['status'] !== 'payment_order.authorized') {
            throw new \Exception(sprintf('Payment Order "%s" is not authorized', $context['token']));
        }

        // The Payment Order is created before the customer is sent to
        // Paygreen, and the cart may have changed since. Only a shortfall is
        // refused: the Payment Order is authorized for a fixed amount, and
        // capturing less of it is legitimate.
        if ($payment->getAmount() > (int) $po['amount']) {
            throw new \Exception(
                sprintf(
                    'Payment Order "%s" authorized %d, but the order now amounts to %d',
                    $context['token'],
                    (int) $po['amount'],
                    $payment->getAmount()
                )
            );
        }

        // There may have been multiple Paygreen operations
        // We convert them to Payment objects
        $payments = $this->paygreenManager->getPaymentsFromPaymentOrder($context['token']);

        $order = $payment->getOrder();
        foreach ($order->getPayments() as $p) {
            $order->removePayment($p);
        }

        foreach ($payments as $p) {
            $order->addPayment($p);
        }
    }

    public function capture(PaymentInterface $payment)
    {
        $this->paygreenManager->capture($payment);
    }

    public function refund(PaymentInterface $payment, $amount = null): Refund
    {
        $refund = $payment->addRefund($amount);

        $this->paygreenManager->refund($payment, $amount);

        return $refund;
    }
}
