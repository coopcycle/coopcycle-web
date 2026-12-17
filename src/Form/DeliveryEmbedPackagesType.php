<?php

namespace AppBundle\Form;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\PackageSet;
use AppBundle\Entity\Task;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Step 2 of the embedded delivery form: what is being delivered.
 *
 * Skipped entirely when the form is configured with neither a package set nor
 * a weight. @see DeliveryEmbedFlow::loadStepsConfig()
 */
class DeliveryEmbedPackagesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) use ($options) {

            $event->getForm()->add('tasks', CollectionType::class, [
                'entry_type' => TaskType::class,
                'entry_options' => [
                    'constraints' => [
                        new Assert\Valid(groups: [DeliveryEmbedFlow::GROUP_PACKAGES]),
                    ],
                    // Addresses and timing were asked for on the previous step.
                    'with_address' => false,
                    'with_package_set' => $options['with_package_set'],
                    'with_packages_required' => null !== $options['with_package_set'],
                    'with_weight' => $options['with_weight'],
                    'with_weight_required' => $options['with_weight'],
                ],
                'prototype_data' => new Task(),
            ]);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Delivery::class,
            'with_package_set' => null,
            'with_weight' => false,
            // Disable CSRF protection to allow being used in iframes
            // @see https://github.com/coopcycle/coopcycle-web/issues/735
            'csrf_protection' => false,
        ]);

        $resolver->setAllowedTypes('with_package_set', ['null', PackageSet::class]);
    }

    /**
     * @see DeliveryEmbedItineraryType::getBlockPrefix()
     */
    public function getBlockPrefix(): string
    {
        return 'delivery';
    }
}
