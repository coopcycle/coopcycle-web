<?php

namespace AppBundle\Form\Restaurant;

use AppBundle\LoopEat\Client;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LoopeatType extends AbstractType
{
    public function __construct(private Client $client)
    {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $initiative = $this->client->initiative();

        $builder->add('enabled', CheckboxType::class, [
            'label' => 'restaurant.form.loopeat_enabled.label',
            'label_translation_parameters' => [
                '%name%' => $initiative['name'],
            ],
            'required' => false,
            'disabled' => !$options['allow_toggle'],
        ]);

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) use ($initiative) {

            $form = $event->getForm();
            $parentForm = $form->getParent();
            $restaurant = $parentForm->getData();

            $form->get('enabled')->setData($restaurant->isLoopeatEnabled());

            if ($restaurant->isLoopeatEnabled()) {
                $form->add('mandatory', CheckboxType::class, [
                    'label' => 'restaurant.form.loopeat_mandatory.label',
                    'label_translation_parameters' => [
                        '%name%' => $initiative['name'],
                    ],
                    'required' => false,
                    'data' => $restaurant->isLoopeatMandatory(),
                ]);
            }

            if ($restaurant->hasLoopEatCredentials()) {
                $form
                    ->add('disconnect', SubmitType::class, [
                        'label' => 'restaurant.form.loopeat_disconnect.label',
                        'label_translation_parameters' => [
                            '%name%' => $initiative['name'],
                        ],
                    ]);
            }
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {

            $form = $event->getForm();
            $parentForm = $form->getParent();
            $restaurant = $parentForm->getData();

            $enabled = $form->get('enabled')->getData();
            $restaurant->setLoopeatEnabled($enabled);

            if ($form->has('mandatory')) {
                $restaurant->setLoopeatMandatory($form->get('mandatory')->getData());
            } else {
                $restaurant->setLoopeatMandatory(false);
            }

            if ($form->getClickedButton() && 'disconnect' === $form->getClickedButton()->getName()) {
                $restaurant->clearLoopEatCredentials();
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
            'allow_toggle' => false,
        ));
    }
}
