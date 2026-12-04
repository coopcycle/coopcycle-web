<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Enum\SubcontractingPriceMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SubcontractorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'form.subcontracting.subcontractor.name.label',
            ])
            ->add('baseUrl', UrlType::class, [
                'label' => 'form.subcontracting.base_url.label',
                'help' => 'form.subcontracting.subcontractor.base_url.help',
                'default_protocol' => 'https',
            ])
            ->add('clientId', TextType::class, [
                'label' => 'form.subcontracting.subcontractor.client_id.label',
                'help' => 'form.subcontracting.subcontractor.client_id.help',
            ])
            ->add('clientSecret', TextType::class, [
                'label' => 'form.subcontracting.subcontractor.client_secret.label',
            ])
            ->add('priceMode', EnumType::class, [
                'label' => false,
                'class' => SubcontractingPriceMode::class,
                'choice_label' => fn (SubcontractingPriceMode $priceMode): string =>
                    sprintf('form.subcontracting.subcontractor.price_mode.%s', $priceMode->value),
                'expanded' => true,
            ])
            ->add('sharePercent', IntegerType::class, [
                'label' => 'form.subcontracting.subcontractor.share_percent.label',
                'help' => 'form.subcontracting.subcontractor.share_percent.help',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 100],
            ])
            ->add('acceptTimeout', IntegerType::class, [
                'label' => 'form.subcontracting.subcontractor.accept_timeout.label',
                'help' => 'form.subcontracting.subcontractor.accept_timeout.help',
                'attr' => ['min' => 1],
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'form.subcontracting.subcontractor.enabled.label',
                'help' => 'form.subcontracting.subcontractor.enabled.help',
                'required' => false,
            ])
            ->add('rules', CollectionType::class, [
                'label' => 'form.subcontracting.subcontractor.rules.label',
                'help' => 'form.subcontracting.subcontractor.rules.help',
                'entry_type' => SubcontractorRuleType::class,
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
            'data_class' => Subcontractor::class,
        ]);
    }
}
