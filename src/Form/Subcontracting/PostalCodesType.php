<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A list of postal codes, typed as one comma-separated string.
 */
class PostalCodesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            fn (?array $postalCodes): string => implode(', ', $postalCodes ?? []),
            fn (?string $text): array => array_values(array_unique(array_filter(
                array_map(fn (string $postalCode): string => trim($postalCode), explode(',', $text ?? '')),
                fn (string $postalCode): bool => !empty($postalCode)
            )))
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'required' => false,
            'help' => 'form.subcontracting.postal_codes.help',
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
