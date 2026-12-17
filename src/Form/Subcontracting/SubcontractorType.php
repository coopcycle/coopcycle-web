<?php

declare(strict_types=1);

namespace AppBundle\Form\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Enum\SubcontractingPriceMode;
use AppBundle\Service\Subcontracting\ConnectionCode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class SubcontractorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'form.subcontracting.subcontractor.name.label',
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

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) {
            /** @var Subcontractor $subcontractor */
            $subcontractor = $event->getData();
            $isNew = is_null($subcontractor->getId());

            $event->getForm()->add('connectionCode', TextareaType::class, [
                'label' => 'form.subcontracting.subcontractor.connection_code.label',
                'help' => $isNew ? 'form.subcontracting.subcontractor.connection_code.help' : 'form.subcontracting.subcontractor.connection_code.reconnect_help',
                'mapped' => false,
                'required' => $isNew,
                'constraints' => array_merge($isNew ? [new Assert\NotBlank()] : [], [
                    new Assert\Callback(function (?string $code, ExecutionContextInterface $context) {
                        if (is_null(self::connectionCode($code))) {
                            $context->buildViolation('subcontracting.connection_code.invalid')->addViolation();
                        }
                    }),
                ]),
                'attr' => ['rows' => 3, 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ]);
        });

        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event) {
            /** @var Subcontractor $subcontractor */
            $subcontractor = $event->getData();
            // A wrong code is reported by the constraint of the field
            $connectionCode = self::connectionCode($event->getForm()->get('connectionCode')->getData());

            if (!$connectionCode instanceof ConnectionCode) {
                return;
            }

            $subcontractor
                ->setBaseUrl($connectionCode->baseUrl)
                ->setClientId($connectionCode->clientId)
                ->setClientSecret($connectionCode->clientSecret)
                ->setEventSecret($connectionCode->eventSecret);
        });
    }

    /**
     * @return ConnectionCode|false|null false when nothing was pasted, null when it is not a code
     */
    private static function connectionCode(?string $code): ConnectionCode|false|null
    {
        if ('' === trim((string) $code)) {
            return false;
        }

        try {
            return ConnectionCode::fromString((string) $code);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Subcontractor::class,
        ]);
    }
}
