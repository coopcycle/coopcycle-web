<?php

namespace AppBundle\Form;

use AppBundle\Entity\Delivery;
use libphonenumber\PhoneNumberFormat;
use Misd\PhoneNumberBundle\Form\Type\PhoneNumberType;
use Misd\PhoneNumberBundle\Validator\Constraints\PhoneNumber as AssertPhoneNumber;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Last step of the embedded delivery form: who to contact, and who to bill.
 */
class DeliveryEmbedContactType extends AbstractType
{
    public function __construct(private readonly string $country)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'mapped' => false,
                'label' => 'form.delivery_embed.name.label',
                'help' => 'form.delivery_embed.name.help',
                'constraints' => [
                    new Assert\NotBlank(groups: [DeliveryEmbedFlow::GROUP_CONTACT]),
                ],
            ])
            ->add('email', EmailType::class, [
                'mapped' => false,
                'label' => 'form.email',
                'translation_domain' => 'NucleosProfileBundle',
                'constraints' => [
                    new Assert\NotBlank(groups: [DeliveryEmbedFlow::GROUP_CONTACT]),
                    new Assert\Email(groups: [DeliveryEmbedFlow::GROUP_CONTACT]),
                ],
            ])
            ->add('telephone', PhoneNumberType::class, [
                'mapped' => false,
                'format' => PhoneNumberFormat::NATIONAL,
                'default_region' => strtoupper($this->country),
                'label' => 'form.delivery_embed.telephone.label',
                'constraints' => [
                    new Assert\NotBlank(groups: [DeliveryEmbedFlow::GROUP_CONTACT]),
                    new AssertPhoneNumber(groups: [DeliveryEmbedFlow::GROUP_CONTACT]),
                ],
            ])
            ->add('billingAddress', AddressType::class, [
                'mapped' => false,
                'extended' => true,
                'with_widget' => true,
                'with_description' => false,
                'label' => false,
                'required' => false,
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {

            $form = $event->getForm();

            $delivery = $form->getData();
            $contactName = $form->get('name')->getData();

            foreach ($delivery->getTasks() as $task) {
                if (null !== $task->getAddress()) {
                    $task->getAddress()->setContactName($contactName);
                }
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Delivery::class,
            // Disable CSRF protection to allow being used in iframes
            // @see https://github.com/coopcycle/coopcycle-web/issues/735
            'csrf_protection' => false,
        ]);
    }

    /**
     * @see DeliveryEmbedItineraryType::getBlockPrefix()
     */
    public function getBlockPrefix(): string
    {
        return 'delivery';
    }
}
