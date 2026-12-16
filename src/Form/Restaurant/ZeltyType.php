<?php

namespace AppBundle\Form\Restaurant;

use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyConnectService;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ZeltyType extends AbstractType
{
    public function __construct(
        private readonly ZeltyConnectService $connectService,
        private readonly ZeltyClient $zeltyClient,
        private readonly ZeltyDeliveryFeeDish $deliveryFeeDish,
        private readonly TranslatorInterface $translator,
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('zeltyApiKey', TextType::class, [
            'label'     => 'restaurant.form.zelty_api_key',
            'help'      => 'restaurant.form.zelty_api_key.help',
            'help_html' => true,
            'required'  => false,
            'mapped'    => false,
        ]);

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) {
            $restaurant = $event->getForm()->getParent()->getData();

            $event->getForm()->get('zeltyApiKey')->setData(
                $restaurant?->getMaskedZeltyApiKey()
            );

            // The dish select is rendered (hidden) even before an API key is set,
            // so the AJAX "connect" flow can reveal it without a page reload.
            if ($restaurant?->getId() !== null) {
                $event->getForm()->add('zeltyDeliveryFeeDishId', HiddenType::class, [
                    'mapped' => false,
                    'attr'   => ['data-restaurant-id' => (string) $restaurant->getId()],
                ]);
                $event->getForm()->get('zeltyDeliveryFeeDishId')
                    ->setData($restaurant->getZeltyDeliveryFeeDishId());

                $event->getForm()->add('zeltyTransactionMethod', HiddenType::class, [
                    'mapped' => false,
                    'attr'   => ['data-restaurant-id' => (string) $restaurant->getId()],
                ]);
                $event->getForm()->get('zeltyTransactionMethod')
                    ->setData($restaurant->getZeltyTransactionMethod());
            }
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            $form = $event->getForm();
            if (!$form->isValid()) {
                return;
            }

            $restaurant = $form->getParent()->getData();

            $this->handleApiKey($form, $restaurant);
            $this->handleDeliveryFeeDishId($form, $restaurant);
            $this->handleTransactionMethod($form, $restaurant);
        });
    }

    private function handleApiKey(\Symfony\Component\Form\FormInterface $form, mixed $restaurant): void
    {
        $newApiKey = $form->get('zeltyApiKey')->getData();

        if (empty($newApiKey)) {
            return;
        }

        // User left the masked placeholder untouched — no change.
        if ($restaurant->hasZeltyApiKey() && $newApiKey === $restaurant->getMaskedZeltyApiKey()) {
            return;
        }

        if ($newApiKey === $restaurant->getZeltyApiKey()) {
            return;
        }

        $this->connectService->connect($restaurant, $newApiKey);
    }

    private function handleTransactionMethod(\Symfony\Component\Form\FormInterface $form, mixed $restaurant): void
    {
        if (!$form->has('zeltyTransactionMethod')) {
            return;
        }

        $restaurant->setZeltyTransactionMethod($form->get('zeltyTransactionMethod')->getData());
    }

    /**
     * The dish id can be typed in by hand (ZeltyDishSelect offers a free-text
     * field next to the picker), and an id Zelty does not know makes it refuse
     * every order the restaurant sends. Check a changed id before storing it,
     * rather than finding out one rejected order at a time.
     */
    private function handleDeliveryFeeDishId(\Symfony\Component\Form\FormInterface $form, mixed $restaurant): void
    {
        if (!$form->has('zeltyDeliveryFeeDishId')) {
            return;
        }

        $previous = $restaurant->getZeltyDeliveryFeeDishId();

        $dishId = $form->get('zeltyDeliveryFeeDishId')->getData();
        $dishId = $dishId !== null && $dishId !== '' ? (int) $dishId : null;

        // Unchanged: no reason to call Zelty on every ordinary save of the
        // restaurant form.
        if ($dishId === $previous) {
            return;
        }

        if ($dishId === null) {
            // Clearing it while orders are being pushed would leave the shop
            // sending a fee it has no line for, which Zelty refuses — the same
            // breakage the enable gate exists to prevent, through another door.
            if ($restaurant->isZeltyOrdersEnabled()) {
                $this->reject($form, 'restaurant.form.zelty_delivery_fee_dish.required_while_orders_enabled');

                return;
            }

            $restaurant->setZeltyDeliveryFeeDishId(null);

            return;
        }

        $restaurant->setZeltyDeliveryFeeDishId($dishId);

        if (!$restaurant->hasZeltyApiKey()) {
            return;
        }

        try {
            $this->zeltyClient->setRestaurant($restaurant);
            $exists = $this->deliveryFeeDish->exists($restaurant);
        } catch (ExceptionInterface $e) {
            // Zelty being unreachable is not the admin's mistake; let the save
            // through rather than blocking an unrelated edit on it.
            return;
        }

        if ($exists) {
            return;
        }

        $restaurant->setZeltyDeliveryFeeDishId($previous);
        $this->reject($form, 'restaurant.form.zelty_delivery_fee_dish.unknown', ['%id%' => $dishId]);
    }

    /**
     * Attached to the root form on purpose: zeltyDeliveryFeeDishId is a
     * HiddenType with no error slot in the template, so a violation on the
     * field itself would render nowhere.
     */
    private function reject(\Symfony\Component\Form\FormInterface $form, string $message, array $params = []): void
    {
        $form->getRoot()->addError(new FormError($this->translator->trans($message, $params)));
    }
}
