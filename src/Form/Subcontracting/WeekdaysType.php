<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use Carbon\CarbonImmutable;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Days of the week as ISO-8601 numbers (1 = Monday), labelled in the
 * current locale.
 */
class WeekdaysType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $monday = CarbonImmutable::now()->locale(\Locale::getDefault())->startOfWeek(CarbonImmutable::MONDAY);

        $choices = [];
        foreach (range(1, 7) as $isoWeekday) {
            $choices[ucfirst($monday->addDays($isoWeekday - 1)->isoFormat('dddd'))] = $isoWeekday;
        }

        $resolver->setDefaults([
            'choices' => $choices,
            'choice_translation_domain' => false,
            'multiple' => true,
            'expanded' => true,
            'required' => false,
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
