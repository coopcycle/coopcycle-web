<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\ClosingRule;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A ClosingRule with plain date-time inputs. The ClosingRuleType used for
 * restaurants hides its dates behind a JavaScript date range picker.
 */
class ClosedPeriodType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('startDate', DateTimeType::class, [
                'label' => 'form.subcontracting.closed_period.start.label',
                'widget' => 'single_text',
            ])
            ->add('endDate', DateTimeType::class, [
                'label' => 'form.subcontracting.closed_period.end.label',
                'widget' => 'single_text',
            ])
            ->add('reason', TextType::class, [
                'label' => 'restaurant.closingForm.reason.label',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ClosingRule::class,
        ]);
    }
}
