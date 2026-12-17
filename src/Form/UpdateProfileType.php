<?php

namespace AppBundle\Form;

use AppBundle\Entity\User;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Store;
use AppBundle\LoopEat\Client as LoopeatClient;
use AppBundle\Validator\Constraints\GuestCustomerWithSameEmailExists as AssertGuestCustomerWithSameEmailExists;
use libphonenumber\PhoneNumberFormat;
use Misd\PhoneNumberBundle\Form\Type\PhoneNumberType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\OptionsResolver\Options;

class UpdateProfileType extends AbstractType
{
    private $countryIso;

    public function __construct(
        private TranslatorInterface $translator,
        private LoopeatClient $loopeatClient,
        private AuthorizationCheckerInterface $authorizationChecker,
        string $countryIso)
    {
        $this->countryIso = strtoupper($countryIso);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, [
                'label' => 'profile.username',
                'required' => false,
            ])
            ->add('fullName', TextType::class, [
                'label' => 'profile.fullName',
                'required' => false,
                'property_path' => 'customer.fullName',
            ])
            ->add('telephone', PhoneNumberType::class, [
                'label' => 'profile.telephone',
                'format' => PhoneNumberFormat::NATIONAL,
                'default_region' => strtoupper($this->countryIso),
                'required' => false,
            ]);

        $isAdmin = $this->authorizationChecker->isGranted('ROLE_ADMIN');

        if ($options['with_admin_controls'] && $isAdmin) {
            $builder
                ->add('quotesAllowed', CheckboxType::class, [
                'label' => 'form.user.quotes_allowed.label',
                'required' => false,
            ])->add('tags', TagsType::class, [
                'label' => 'adminDashboard.tags.title',
                'property_path' => 'customer.tags'
            ]);
        }

        $builder->addEventListener(
            FormEvents::PRE_SET_DATA,
            function (FormEvent $event) use ($options, $isAdmin) {

                $form = $event->getForm();
                $user = $event->getData();

                // Only an admin may retype the address. Keep this in
                // lockstep with the AssertGuestCustomerWithSameEmailExists
                // gate in configureOptions(): Symfony silently drops
                // violations aimed at a *disabled* field, so a constraint
                // added while this is disabled would fail the form with
                // nothing on screen to explain it.
                $form
                    ->add('email', EmailType::class, [
                        'label' => 'profile.email',
                        'disabled' => !$isAdmin,
                    ]);

                if ($options['with_admin_controls'] && $isAdmin) {
                    $form
                        ->add('enabled', CheckboxType::class, [
                            'label' => 'user.edit.enabled.label',
                            'required' => false
                        ]);
                }

                if ($isAdmin && $options['with_roles'] && !empty($options['editable_roles'])) {
                    $data = array_filter($user->getRoles(), function ($role) use ($options) {
                        return in_array($role, $options['editable_roles']);
                    });
                    $choices = array_combine($options['editable_roles'], $options['editable_roles']);
                    $event->getForm()->add('roles', ChoiceType::class, [
                        // Use mapped = false for security reasons
                        'mapped' => false,
                        'choices' => $choices,
                        'choice_label' => function ($value, $key, $index) {
                            return $this->translator->trans("roles.{$key}.help");
                        },
                        'expanded' => true,
                        'multiple' => true,
                        'data' => $data
                    ]);
                }

                if ($user->getCustomer()->hasLoopEatCredentials()) {

                    $initiative = $this->loopeatClient->initiative();

                    $event->getForm()->add('loopeatDisconnect', SubmitType::class, [
                        'label' => 'profile.loopeat.disconnect',
                        'label_translation_parameters' => [
                            '%name%' => $initiative['name'],
                        ]
                    ]);
                }

                if ($user->hasRole('ROLE_RESTAURANT') && $options['with_restaurants']) {
                    $event->getForm()->add('restaurants', CollectionType::class, array(
                        'entry_type' => EntityType::class,
                        'entry_options' => array(
                            'label' => 'Restaurants',
                            'class' => LocalBusiness::class,
                            'choice_label' => 'name',
                        ),
                        'allow_add' => true,
                        'allow_delete' => true,
                        'label' => 'profile.managedRestaurants'
                    ));
                }

                if ($user->hasRole('ROLE_STORE') && $options['with_stores']) {
                    $event->getForm()->add('stores', CollectionType::class, array(
                        'entry_type' => EntityType::class,
                        'entry_options' => array(
                            'label' => 'Stores',
                            'class' => Store::class,
                            'choice_label' => 'name',
                        ),
                        'allow_add' => true,
                        'allow_delete' => true,
                        'label' => 'profile.managedStores'
                    ));
                }
            }
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
           'data_class' => User::class,
           'with_restaurants' => false,
           'with_stores' => false,
           'with_roles' => false,
           'with_admin_controls' => true,
           'editable_roles' => []
        ));

        // Scoped to this form on purpose, *not* registered globally on User:
        // RegistrationInitializeListener adopts a returning guest's Customer
        // at REGISTRATION_SUCCESS, which fires *after* validation -- a global
        // constraint would reject every returning guest who signs up.
        // Mirrors the email field's own 'disabled' => !$isAdmin.
        $resolver->setDefault('constraints', function (Options $options) {
            return $this->authorizationChecker->isGranted('ROLE_ADMIN')
                ? [new AssertGuestCustomerWithSameEmailExists()]
                : [];
        });
    }
}
