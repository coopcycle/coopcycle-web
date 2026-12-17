<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ContractorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('store', EntityType::class, [
                'label' => 'form.subcontracting.contractor.store.label',
                'help' => 'form.subcontracting.contractor.store.help',
                'class' => Store::class,
                'query_builder' => fn (EntityRepository $repository) => $repository->createQueryBuilder('s')->orderBy('s.name', 'ASC'),
                'choice_label' => 'name',
                'placeholder' => '',
            ])
            ->add('baseUrl', UrlType::class, [
                'label' => 'form.subcontracting.base_url.label',
                'help' => 'form.subcontracting.contractor.base_url.help',
                'default_protocol' => 'https',
            ])
            ->add('eventSecret', TextType::class, [
                'label' => 'form.subcontracting.event_secret.label',
                'help' => 'form.subcontracting.contractor.event_secret.help',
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
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contractor::class,
        ]);
    }
}
