<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\SubcontractorRule;
use AppBundle\Entity\Zone;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SubcontractorRuleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('stores', EntityType::class, [
                'label' => 'form.subcontracting.rule.stores.label',
                'help' => 'form.subcontracting.rule.empty_matches_all',
                'class' => Store::class,
                'query_builder' => fn (EntityRepository $repository) => $repository->createQueryBuilder('s')->orderBy('s.name', 'ASC'),
                'choice_label' => 'name',
                'multiple' => true,
                'required' => false,
            ])
            ->add('zones', EntityType::class, [
                'label' => 'form.subcontracting.rule.zones.label',
                'help' => 'form.subcontracting.rule.empty_matches_all',
                'class' => Zone::class,
                'choice_label' => 'name',
                'multiple' => true,
                'required' => false,
            ])
            ->add('postalCodes', PostalCodesType::class, [
                'label' => 'form.subcontracting.rule.postal_codes.label',
            ])
            ->add('weekdays', WeekdaysType::class, [
                'label' => 'form.subcontracting.rule.weekdays.label',
                'help' => 'form.subcontracting.rule.empty_matches_all',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubcontractorRule::class,
        ]);
    }
}
