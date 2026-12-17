<?php

namespace AppBundle\Action\Order;

use AppBundle\Api\Dto\PaymentMethodsOutput;
use AppBundle\Service\GiftCard\GiftCardManager;
use AppBundle\Service\PaygreenManager;
use AppBundle\Service\SettingsManager;
use Sylius\Component\Payment\Model\PaymentInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class PaymentMethods
{
    private $cashEnabled;
    private $edenredEnabled;

    public function __construct(
        private SettingsManager $settingsManager,
        private PaygreenManager $paygreenManager,
        private GiftCardManager $giftCardManager,
        bool $cashEnabled,
        bool $edenredEnabled)
    {
        $this->cashEnabled = $cashEnabled;
        $this->edenredEnabled = $edenredEnabled;
    }

    public function __invoke($data): PaymentMethodsOutput
    {
        $output = new PaymentMethodsOutput();

        if ($this->settingsManager->supportsCardPayments()) {
            $output->addMethod('card');
        }

        if ($this->cashEnabled || $data->supportsCashOnDelivery()) {
            $output->addMethod('cash_on_delivery');
        }

        // A gift card and a meal voucher cannot be combined -- the pair
        // double-counts the platform fee at invoicing, and GiftCardManager
        // resolves it by dropping the gift card. Offering the choice here
        // would let a client pick the one option that silently costs the
        // customer their gift card.
        $hasGiftCard = $this->giftCardManager->isApplied($data);

        if (!$hasGiftCard && $this->edenredEnabled && $data->supportsEdenred()) {
            // TODO Also check if balance is > 0
            $output->addMethod('edenred');
        }

        // Meal vouchers (& Paygreen wallets) do not depend on the gateway used for cards:
        // a shop may process cards with Stripe & meal vouchers with Paygreen
        if ($data->supportsPaygreen()) {
            $paygreenPlatforms = $this->paygreenManager->getEnabledPlatforms($data->getRestaurant()->getPaygreenShopId());

            if (!$hasGiftCard) {
                if (in_array('restoflash', $paygreenPlatforms)) {
                    $output->addMethod('restoflash');
                }
                if (in_array('conecs', $paygreenPlatforms)) {
                    $output->addMethod('conecs');
                }
                if (in_array('swile', $paygreenPlatforms)) {
                    $output->addMethod('swile');
                }
            }
            if (in_array('google_pay', $paygreenPlatforms)) {
                $output->addMethod('google_pay');
            }
            if (in_array('apple_pay', $paygreenPlatforms)) {
                $output->addMethod('apple_pay');
            }
        }

        return $output;
    }
}
