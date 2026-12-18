<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\Store;
use AppBundle\Form\Type\QueryBuilder\OrderByNameQueryBuilder;
use AppBundle\Entity\Subcontracting\Contractor;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ContractorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('baseUrl', UrlType::class, [
                'label' => 'form.subcontracting.base_url.label',
                'help' => 'form.subcontracting.contractor.base_url.help',
                'default_protocol' => 'https',
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'form.subcontracting.contractor.enabled.label',
                'help' => 'form.subcontracting.contractor.enabled.help',
                'required' => false,
            ])
            ->add('closedWeekdays', WeekdaysType::class, [
                'label' => 'form.subcontracting.contractor.closed_weekdays.label',
            ])
            ->add('closingRules', CollectionType::class, [
                'label' => 'form.subcontracting.contractor.closing_rules.label',
                'entry_type' => ClosedPeriodType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
            ])
            ->add('acceptanceRules', CollectionType::class, [
                'label' => 'form.subcontracting.contractor.acceptance_rules.label',
                'help' => 'form.subcontracting.contractor.acceptance_rules.help',
                'entry_type' => AcceptanceRuleType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
            ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) {
            /** @var Contractor $contractor */
            $contractor = $event->getData();
            $isNew = is_null($contractor->getId());

            $event->getForm()->add('store', EntityType::class, [
                'label' => 'form.subcontracting.contractor.store.label',
                'help' => $isNew ? 'form.subcontracting.contractor.store.new.help' : 'form.subcontracting.contractor.store.help',
                'class' => Store::class,
                'query_builder' => fn (EntityRepository $repository) => $repository->createQueryBuilder('s')->orderBy('s.name', 'ASC'),
                'choice_label' => 'name',
                'placeholder' => $isNew ? 'form.subcontracting.contractor.store.new' : '',
                'required' => !$isNew,
            ]);

            if ($isNew) {
                $event->getForm()->add('storeName', TextType::class, [
                    'label' => 'form.subcontracting.contractor.store_name.label',
                    'mapped' => false,
                    'required' => false,
                ]);
                $event->getForm()->add('storePricingRuleSet', EntityType::class, [
                    'label' => 'form.store_type.pricing_rule_set.label',
                    'help' => 'form.subcontracting.contractor.store_pricing_rule_set.help',
                    'class' => PricingRuleSet::class,
                    'choice_label' => 'name',
                    'query_builder' => new OrderByNameQueryBuilder(),
                    'placeholder' => 'form.store_type.pricing_rule_set.placeholder',
                    'mapped' => false,
                    'required' => false,
                ]);
            }
        });

        // A coop is usually new to us: its store is made with it
        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event) {
            /** @var Contractor $contractor */
            $contractor = $event->getData();
            $form = $event->getForm();

            if (!$form->has('storeName') || !is_null($contractor->getStore())) {
                return;
            }

            $storeName = trim((string) $form->get('storeName')->getData());

            if ('' === $storeName) {
                return;
            }

            $store = new Store();
            $store->setName($storeName);
            $store->setPricingRuleSet($form->get('storePricingRuleSet')->getData());
            $contractor->setStore($store);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contractor::class,
        ]);
    }
}
