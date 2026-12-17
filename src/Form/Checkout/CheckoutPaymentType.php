<?php

namespace AppBundle\Form\Checkout;

use AppBundle\Edenred\Authentication as EdenredAuthentication;
use AppBundle\Edenred\Client as EdenredPayment;
use AppBundle\Form\StripePaymentType;
use AppBundle\Payment\GatewayResolver;
use AppBundle\Service\GiftCard\GiftCardManager;
use AppBundle\Service\PaygreenManager;
use AppBundle\Service\SettingsManager;
use AppBundle\Sylius\Customer\CustomerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Webmozart\Assert\Assert;

class CheckoutPaymentType extends AbstractType
{
    public function __construct(
        private GatewayResolver $gatewayResolver,
        private EdenredAuthentication $edenredAuthentication,
        private EdenredPayment $edenredPayment,
        private SettingsManager $settingsManager,
        private PaygreenManager $paygreenManager,
        private GiftCardManager $giftCardManager,
        private bool $cashEnabled)
    { }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('stripePayment', StripePaymentType::class, ['label' => false]);

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) {

            $form = $event->getForm();
            $checkoutPayment = $event->getData();
            $order = $checkoutPayment->getOrder();

            $choices = [];

            if ($this->settingsManager->supportsCardPayments()) {
                // Card payment is supposedly always supported if gateway is configured, even for Paygreen
                $choices['Credit card'] = 'card';
            }

            // A gift card cannot be combined with a meal voucher: the two
            // together double-count the platform fee at invoicing, so
            // GiftCardManager refuses the pair. It refuses it by quietly
            // dropping the gift card, which from the customer's side looks
            // like being charged twice for an order they had already paid
            // for. So the choice is not offered at all.
            $hasGiftCard = $this->giftCardManager->isApplied($order);

            $hasValidEdenredCredentials = false;
            if (!$hasGiftCard && $order->supportsEdenred()) {
                $hasValidEdenredCredentials = $this->edenredPayment->hasValidCredentials($order->getCustomer());
                if ($hasValidEdenredCredentials) {
                    $edenredAmount = $this->edenredPayment->getMaxAmount($order);
                    if ($edenredAmount > 0) {
                        $choices['Edenred'] = 'edenred';
                    }
                } else {
                    // The customer will be presented with the button
                    // to connect his/her Edenred account
                    $choices['Edenred'] = 'edenred';
                }
            }

            // Meal vouchers do not depend on the gateway used for cards:
            // a shop may process cards with Stripe & meal vouchers with Paygreen
            if (!$hasGiftCard && $order->supportsPaygreen()) {
                $paygreenPlatforms = $this->paygreenManager->getEnabledPlatforms($order->getRestaurant()->getPaygreenShopId());
                if (in_array('restoflash', $paygreenPlatforms)) {
                    $choices['Restoflash'] = 'restoflash';
                }
                if (in_array('conecs', $paygreenPlatforms)) {
                    $choices['Conecs'] = 'conecs';
                }
                if (in_array('swile', $paygreenPlatforms)) {
                    $choices['Swile'] = 'swile';
                }
            }

            switch ($this->gatewayResolver->resolveForOrder($order)) {
                case 'mercadopago':
                    // @see https://www.mercadopago.com.br/developers/en/guides/payments/api/receiving-payment-by-card/
                    $form
                        ->add('paymentMethod', HiddenType::class, [
                            'mapped' => false,
                        ])
                        ->add('installments', HiddenType::class, [
                            'mapped' => false,
                        ])
                        ->add('issuer', HiddenType::class, [
                            'mapped' => false,
                        ])
                        ->add('payerEmail', HiddenType::class, [
                            'mapped' => false,
                        ]);
                    break;
                case 'pawapay':
                    if (!$order->getRestaurant()->isPawapayEnabled()) {
                        // FIXME
                        // Actually for pawaPay it should not be "CARD"
                        // but something else like "MOBILE_PAYMENT"
                        unset($choices['Credit card']);
                    }
                    break;
            }

            if ($this->cashEnabled || $order->supportsCashOnDelivery()) {
                $choices['Cash on delivery'] = 'cash_on_delivery';
            }

            // Covered in full: there is nothing to charge whichever method
            // is picked, so a picker only invites the customer to make a
            // meaningless choice -- and, worse, to walk into a hosted
            // payment page for an amount of zero. One choice means the form
            // preselects it below and the page renders no picker at all.
            if ($hasGiftCard && ($order->getTotal() - $order->getGiftCardTotal()) <= 0
                && array_key_exists('Credit card', $choices)) {
                $choices = ['Credit card' => 'card'];
            }

            $form
                ->add('method', ChoiceType::class, [
                    'label' => count($choices) > 1 ? 'form.checkout_payment.method.label' : false,
                    'choices' => $choices,
                    'choice_attr' => function($choice, $key, $value) use ($order, $hasValidEdenredCredentials) {

                        if (null !== $order->getCustomer()) {

                            Assert::isInstanceOf($order->getCustomer(), CustomerInterface::class);

                            switch ($value) {
                                case 'edenred':
                                    return [
                                        'data-edenred-is-connected' => $hasValidEdenredCredentials,
                                        'data-edenred-authorize-url' => $this->edenredAuthentication->getAuthorizeUrl($order)
                                    ];
                            }
                        }

                        return [];
                    },
                    'mapped' => false,
                    'expanded' => true,
                    'multiple' => false,
                    'data' => count($choices) === 1 ? 'card' : null
                ]);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CheckoutPayment::class,
        ]);
    }
}
