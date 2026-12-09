<?php

namespace AppBundle\Form;

use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\PackageSet;
use AppBundle\Entity\Store;
use AppBundle\Entity\TimeSlot;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Constraints;
use Symfony\Contracts\Translation\TranslatorInterface;

class EmbedSettingsType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'form.embed_settings.name.label',
                'help' => 'form.embed_settings.name.help',
                'constraints' => [
                    new Constraints\NotBlank(),
                    new Constraints\Length(max: 255),
                ],
            ])
            // First, as it decides what the settings below default to
            ->add('store', EntityType::class, array(
                'required' => false,
                'placeholder' => 'form.embed_settings.store.placeholder',
                'label' => 'form.embed_settings.store.label',
                'help' => 'form.embed_settings.store.help',
                'class' => Store::class,
                'choice_label' => 'name',
                // What the form inherits from each store, so that the page can
                // show it without a round-trip
                'choice_attr' => function (?Store $store) {
                    if (null === $store) {
                        return [];
                    }

                    return [
                        'data-pricing-rule-set' => $store->getPricingRuleSet()?->getName() ?? '',
                        'data-time-slot' => $store->getTimeSlot()?->getName() ?? '',
                        'data-package-set' => $store->getPackageSet()?->getName() ?? '',
                        'data-with-weight' => $store->isWeightRequired() ? '1' : '0',
                    ];
                },
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('s')->orderBy('s.name', 'ASC');
                }
            ))
            ->add('overridePricingRuleSet', CheckboxType::class, [
                'required' => false,
                'label' => 'form.embed_settings.override_pricing_rule_set.label',
            ])
            ->add('pricingRuleSet', EntityType::class, array(
                // Only when not inherited from the store, @see validateSettings()
                'required' => false,
                'placeholder' => 'form.store_type.pricing_rule_set.placeholder',
                'label' => 'form.store_type.pricing_rule_set.label',
                'class' => PricingRuleSet::class,
                'choice_label' => 'name',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('prs')->orderBy('prs.name', 'ASC');
                }
            ))
            ->add('overrideTimeSlot', CheckboxType::class, [
                'required' => false,
                'label' => 'form.embed_settings.override_time_slot.label',
            ])
            ->add('timeSlot', EntityType::class, array(
                'required' => false,
                'placeholder' => 'form.store_type.time_slot.placeholder',
                'label' => 'form.store_type.time_slot.label',
                'class' => TimeSlot::class,
                'choice_label' => 'name',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('ts')->orderBy('ts.name', 'ASC');
                }
            ))
            ->add('overridePackageSet', CheckboxType::class, [
                'required' => false,
                'label' => 'form.embed_settings.override_package_set.label',
            ])
            ->add('packageSet', EntityType::class, array(
                'required' => false,
                'placeholder' => 'form.store_type.package_set.placeholder',
                'label' => 'form.store_type.package_set.label',
                'class' => PackageSet::class,
                'choice_label' => 'name',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('ps')->orderBy('ps.name', 'ASC');
                }
            ))
            ->add('overrideWithWeight', CheckboxType::class, [
                'required' => false,
                'label' => 'form.embed_settings.override_with_weight.label',
            ])
            ->add('withWeight', CheckboxType::class, [
                'label' => 'form.embed_settings.with_weight.label',
                'required' => false
            ])
            ->add('showHomePage', CheckboxType::class, [
                'label' => 'form.embed_settings.show_home_page.label',
                'required' => false
            ])
            ->add('bannerContent', TextareaType::class, [
                'required' => false,
                'label' => 'form.embed_settings.banner_content.label',
                'help' => 'mardown_formatting.help',
                'attr' => [
                    'rows' => '8',
                    // Picked up by the markdown editor, which turns the
                    // textarea into a CodeMirror and renders the preview
                    'data-preview' => '#banner-content-preview',
                ],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, [$this, 'validateSettings']);
    }

    /**
     * A form without a pricing rule set would price every delivery at 0, and
     * whether it has one depends on the store and on the override flag.
     */
    public function validateSettings(FormEvent $event): void
    {
        $form = $event->getForm();
        /** @var DeliveryForm $deliveryForm */
        $deliveryForm = $form->getData();

        if (null !== $deliveryForm->getEffectivePricingRuleSet()) {
            return;
        }

        $inherited = null !== $deliveryForm->getStore() && !$deliveryForm->isOverridePricingRuleSet();

        if ($inherited) {
            $form->get('store')->addError(new FormError(
                $this->translator->trans('form.embed_settings.store.error.no_pricing_rule_set', [
                    '%store%' => $deliveryForm->getStore()->getName(),
                ])
            ));
        } else {
            $form->get('pricingRuleSet')->addError(new FormError(
                $this->translator->trans('form.embed_settings.pricing_rule_set.error.required')
            ));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
            'data_class' => DeliveryForm::class,
        ));
    }
}
