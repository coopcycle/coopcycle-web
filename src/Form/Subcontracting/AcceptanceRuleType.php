<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\Subcontracting\AcceptanceRule;
use AppBundle\Entity\Zone;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AcceptanceRuleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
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
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AcceptanceRule::class,
        ]);
    }
}
