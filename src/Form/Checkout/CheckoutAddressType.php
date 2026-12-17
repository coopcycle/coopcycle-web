<?php

namespace AppBundle\Form\Checkout;

use AppBundle\Entity\Address;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Form\AddressType;
use AppBundle\LoopEat\Context as LoopEatContext;
use AppBundle\LoopEat\ContextInitializer as LoopEatContextInitializer;
use AppBundle\Utils\PriceFormatter;
use AppBundle\Validator\Constraints\LoopEatOrder;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Form\AbstractType;

class CheckoutAddressType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly PriceFormatter $priceFormatter,
        private readonly LoopEatContext $loopeatContext,
        private readonly LoopEatContextInitializer $loopeatContextInitializer,
        private readonly string $enBoitLePlatUrl)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('shippingAddress', AddressType::class, [
                'label' => false,
            ])
            ->add('notes', TextareaType::class, [
                'required' => false,
                'label' => 'form.checkout_address.notes.label',
                'help' => 'form.checkout_address.notes.help',
                'attr' => ['placeholder' => 'form.checkout_address.notes.placeholder']
            ]);

        $builder->get('shippingAddress')->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) {

            $form = $event->getForm();
            $data = $event->getData();

            // Disable shippingAddress.streetAddress
            $this->disableChildForm($form, 'streetAddress');

            if ($data instanceof Address && $data->getProvider() === Address::PROVIDER_PLUS_CODE) {
                $this->setAddressDescriptionRequired($form, 'description');
            }
        });

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) {

            $form = $event->getForm();
            $order = $event->getData();

            $form->add('customer', CheckoutCustomerType::class, [
                'label' => false,
                // We need to use mapped = false
                // because the form may be submitted "partially"
                // (for example, when toggling reusable packaging)
                'mapped' => false,
                'constraints' => [
                    new Assert\Valid(),
                ],
                'data' => $order->getCustomer(),
            ]);

            if ($order->isTakeaway()) {
                $form->remove('shippingAddress');
            }

            $restaurant = $order->getRestaurant();
            $customer = $order->getCustomer();
            $packagingQuantity = $order->getReusablePackagingQuantity();

            if ($order->isEligibleToReusablePackaging()) {

                $supportsLoopEat = $restaurant->isLoopeatEnabled() && $restaurant->hasLoopEatCredentials();

                // FIXME
                // We need to check if $packagingQuantity > 0

                if (!$order->isMultiVendor() && $supportsLoopEat) {

                    $this->loopeatContextInitializer->initialize($order, $this->loopeatContext);

                    $loopeatMandatory = $restaurant->isLoopeatMandatory();
                    $loopeatOptions = [
                        'required' => false,
                        'label' => 'form.checkout_address.reusable_packaging_loopeat_enabled.label',
                        'attr' => [
                            'data-loopeat' => 'true',
                        ],
                    ];

                    if ($loopeatMandatory) {
                        $loopeatOptions['disabled'] = true;
                        $loopeatOptions['data'] = true;
                        $loopeatOptions['empty_data'] = true;
                    }

                    $form->add('reusablePackagingEnabled', CheckboxType::class, $loopeatOptions);

                } elseif (!$order->isMultiVendor() && $restaurant->isVytalEnabled()) {

                    $form->add('reusablePackagingEnabled', CheckboxType::class, [
                        'required' => false,
                        'label' => 'form.checkout_address.reusable_packaging_vytal_enabled.label',
                        'attr' => [
                            'data-vytal' => 'true',
                        ],
                    ]);

                } elseif (!$order->isMultiVendor() && $restaurant->isEnBoitLePlatEnabled()) {

                    $enBoiteLePlatOptions = [
                        'required' => false,
                        'label' => 'form.checkout_address.reusable_packaging_en_boite_le_plat_enabled.label',
                        'label_translation_parameters' => [
                            '%url%' => $this->enBoitLePlatUrl
                        ],
                        'label_html' => true,
                        'attr' => [
                            'data-en-boite-le-plat' => 'true',
                        ],
                    ];

                    if (!$restaurant->isDepositRefundOptin()) {
                        $enBoiteLePlatOptions['disabled'] = true;
                        $enBoiteLePlatOptions['data'] = true;
                        $enBoiteLePlatOptions['empty_data'] = true;
                    }

                    $form->add('reusablePackagingEnabled', CheckboxType::class, $enBoiteLePlatOptions);

                } elseif ($restaurant->isDepositRefundEnabled() && $restaurant->isDepositRefundOptin()) {

                    $packagingAmount = $order->getReusablePackagingAmount();

                    if ($packagingAmount > 0) {
                        $packagingPrice = sprintf('+ %s', $this->priceFormatter->formatWithSymbol($packagingAmount));
                    } else {
                        $packagingPrice = $this->translator->trans('basics.free');
                    }

                    $form->add('reusablePackagingEnabled', CheckboxType::class, [
                        'required' => false,
                        'label' => 'form.checkout_address.reusable_packaging_enabled.label',
                        'label_translation_parameters' => [
                            '%price%' => $packagingPrice,
                        ],
                        'attr' => [
                            'data-packaging-amount' => $packagingAmount
                        ],
                    ]);
                }
            }

            // When the restaurant accepts quotes and the customer is allowed,
            // we add another submit button
            if (!$order->isMultiVendor() &&
                $restaurant->isQuotesAllowed() && null !== $customer && $customer->hasUser() && $customer->getUser()->isQuotesAllowed()) {
                $form->add('quote', SubmitType::class, [
                    'label' => 'form.checkout_address.quote.label'
                ]);
            }
        });

        // When zero waste is mandatory, the "reusablePackagingEnabled" checkbox is
        // rendered as disabled (pre-checked). Symfony ignores the submitted value of
        // disabled fields and never maps it back to the order, so isReusablePackagingEnabled()
        // would remain false. We force it here, before validation runs (priority > 0),
        // so the order really has reusable packaging enabled and the LoopEatOrder
        // constraint can validate the account connection and balance.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {

            $order = $event->getData();

            if (null === $order) {
                return;
            }

            $restaurant = $order->getRestaurant();

            if (null !== $restaurant
                && !$order->isMultiVendor()
                && $order->isEligibleToReusablePackaging()
                && $restaurant->isLoopeatEnabled()
                && $restaurant->hasLoopEatCredentials()
                && $restaurant->isLoopeatMandatory()) {

                $order->setReusablePackagingEnabled(true);
            }
        }, 1);

    }

    private function disableChildForm(FormInterface $form, $name)
    {
        $child = $form->get($name);

        $config = $child->getConfig();
        $options = $config->getOptions();
        $options['disabled'] = true;

        $form->add($name, get_class($config->getType()->getInnerType()), $options);
    }

    private function setAddressDescriptionRequired(FormInterface $form, $name)
    {
        $child = $form->get($name);

        $config = $child->getConfig();
        $options = $config->getOptions();
        $options['required'] = true;

        $form->add($name, get_class($config->getType()->getInnerType()), $options);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
            'data_class' => Order::class,
        ));

        $resolver->setDefault('constraints', [
            new LoopEatOrder(),
        ]);
    }
}
