<?php

namespace AppBundle\Payment\Gateway;

use AppBundle\Entity\Refund;
use AppBundle\Payment\GatewayInterface;
use AppBundle\Service\StripeManager;
use Sylius\Component\Payment\Model\PaymentInterface;

class Stripe implements GatewayInterface
{
    public function __construct(private StripeManager $stripeManager)
    {}

    public function authorize(PaymentInterface $payment, array $context = [])
    {
        $paymentIntent = $payment->getPaymentIntent();

        if ($paymentIntent !== $context['token']) {
            throw new \Exception('Payment Intent mismatch');
        }

        // The Payment Intent is created before the payment page is submitted,
        // and the cart may have changed in between -- in another tab, or on
        // purpose. The payment then carries the new total while the card only
        // guarantees the old one, and nothing downstream notices: Stripe
        // refuses the capture at delivery time, long after the order was
        // accepted and fulfilled.
        //
        // Capturing *less* than was authorized is legitimate (a gift card
        // applied after the intent was created, for instance), so only a
        // shortfall is refused.
        $authorizedAmount = $payment->getPaymentIntentAmount();

        if (null !== $authorizedAmount && $payment->getAmount() > $authorizedAmount) {

            // Nothing will ever capture this intent now; leaving it alone
            // would hold the customer's funds for about a week.
            try {
                $this->stripeManager->cancelIntent($payment);
            } catch (\Exception $e) {
                // Releasing the hold is best effort, refusing the order is not
            }

            throw new \Exception(
                sprintf(
                    'Payment Intent "%s" authorized %d, but the order now amounts to %d',
                    $paymentIntent,
                    $authorizedAmount,
                    $payment->getAmount()
                )
            );
        }

        if ($payment->requiresUseStripeSDK()) {
            $this->stripeManager->confirmIntent($payment);
        }

        if ($payment->hasToSavePaymentMethod()) {
            $this->stripeManager->attachPaymentMethodToCustomer($payment);
        }
    }

    public function capture(PaymentInterface $payment)
    {
        $this->stripeManager->capture($payment);
    }

    public function refund(PaymentInterface $payment, $amount = null): Refund
    {
        $refund = $payment->addRefund($amount);

        $stripeRefund = $this->stripeManager->refund($payment, $amount);
        $payment->addStripeRefund($stripeRefund);
        $refund->setData(['stripe_refund_id' => $stripeRefund->id]);

        return $refund;
    }
}
