<?php

namespace AppBundle\Form;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Task;
use AppBundle\Entity\TimeSlot;
use AppBundle\Service\RoutingInterface;
use Carbon\Carbon;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Step 1 of the embedded delivery form: where the delivery is picked up and
 * dropped off, and when.
 *
 * Deliberately does *not* extend DeliveryType. Craue revalidates every previous
 * step on each request, so a routing listener inherited by all three steps
 * would fire three RoutingInterface calls per step per request. The addresses
 * belong to this step, so the routing lives here and only here.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/4859
 */
class DeliveryEmbedItineraryType extends AbstractType
{
    public function __construct(private readonly RoutingInterface $routing)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) use ($options) {

            $form = $event->getForm();
            $delivery = $event->getData();

            if (null === $delivery->getId()) {
                $this->applyAsapTiming($delivery);
            }

            $form->add('tasks', CollectionType::class, [
                'entry_type' => TaskType::class,
                'entry_options' => [
                    'constraints' => [
                        new Assert\Valid(groups: [DeliveryEmbedFlow::GROUP_ITINERARY]),
                    ],
                    'with_address' => true,
                    'with_time_slot' => $options['with_time_slot'],
                    // Packages and weight are asked for on the next step.
                    'with_package_set' => null,
                    'with_weight' => false,
                ],
                'prototype_data' => new Task(),
            ]);
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {

            $form = $event->getForm();

            if (!$form->isValid()) {
                return;
            }

            $delivery = $form->getData();

            $coordinates = [];
            foreach ($delivery->getTasks() as $task) {
                if ($address = $task->getAddress()) {
                    if (null !== $address->getGeo()) {
                        $coordinates[] = $address->getGeo();
                    }
                }
            }

            if (count($coordinates) < 2) {
                return;
            }

            $delivery->setDistance($this->routing->getDistance(...$coordinates));
            $delivery->setDuration($this->routing->getDuration(...$coordinates));
            $delivery->setPolyline($this->routing->getPolyline(...$coordinates));
        });
    }

    /**
     * Same defaults as DeliveryType::buildForm() with asap_timing enabled: the
     * embedded form does not ask for a pickup time.
     */
    private function applyAsapTiming(Delivery $delivery): void
    {
        $now = Carbon::now();

        $pickupBefore = clone $now;
        while (($pickupBefore->format('i') % 15) !== 0) {
            $pickupBefore->modify('+1 minute');
        }

        $dropoffBefore = clone $pickupBefore;
        $dropoffBefore->modify('+1 hour');

        $pickupAfter = clone $pickupBefore;
        $pickupAfter->modify('-15 minute');

        $dropoffAfter = clone $dropoffBefore;
        $dropoffAfter->modify('-15 minute');

        $delivery->getPickup()->setDoneBefore($pickupBefore);
        $delivery->getPickup()->setDoneAfter($pickupAfter);
        $delivery->getDropoff()->setDoneAfter($dropoffAfter);
        $delivery->getDropoff()->setDoneBefore($dropoffBefore);
    }

    /**
     * Every task needs a usable address before the delivery can be routed or
     * priced.
     *
     * AddressType only checks the coordinates of an address whose street has
     * been filled in, so an address left entirely empty passes it; the field's
     * "required" attribute is all that stops it in a browser. That is not
     * enough here, because the homepage teaser renders only the dropoff and
     * posts straight into this step.
     */
    public function validateAddresses(Delivery $delivery, ExecutionContextInterface $context): void
    {
        foreach ($delivery->getTasks() as $index => $task) {

            $address = $task->getAddress();

            if (null !== $address && !empty($address->getStreetAddress()) && null !== $address->getGeo()) {
                continue;
            }

            $context->buildViolation('delivery.tasks.address.notBlank')
                ->atPath(sprintf('tasks[%d].address.streetAddress', $index))
                ->addViolation();
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Delivery::class,
            'with_time_slot' => null,
            'constraints' => [
                new Assert\Callback(
                    callback: [$this, 'validateAddresses'],
                    groups: [DeliveryEmbedFlow::GROUP_ITINERARY],
                ),
            ],
            // Disable CSRF protection to allow being used in iframes
            // @see https://github.com/coopcycle/coopcycle-web/issues/735
            'csrf_protection' => false,
        ]);

        $resolver->setAllowedTypes('with_time_slot', ['null', TimeSlot::class]);
    }

    /**
     * Every step of the flow keeps the "delivery" block prefix. Craue builds
     * step forms with FormFactory::create(), not createNamed(), so the block
     * prefix is what keeps field names and ids -- and therefore the form theme,
     * the JS widgets and the Cypress selectors -- stable across steps.
     */
    public function getBlockPrefix(): string
    {
        return 'delivery';
    }
}
