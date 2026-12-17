<?php

namespace AppBundle\Form\Checkout;

use AppBundle\Entity\Sylius\Customer;
use AppBundle\Form\Type\LegalType;
use AppBundle\Form\Type\PhoneNumberType;
use AppBundle\Sylius\Customer\CustomerInterface;
use AppBundle\Validator\Constraints\UserWithSameEmailNotExists as AssertUserWithSameEmailNotExists;
use Nucleos\UserBundle\Util\Canonicalizer;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Misd\PhoneNumberBundle\Validator\Constraints\PhoneNumber as AssertPhoneNumber;
use Symfony\Component\Form\AbstractType;

class CheckoutCustomerType extends AbstractType
{
    public function __construct(
        private readonly Canonicalizer $canonicalizer,
        private readonly RepositoryInterface $customerRepository)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) {

            $form = $event->getForm();
            $parentForm = $form->getParent();

            $order = $parentForm->getData();
            $customer = $order->getCustomer();

            if (null === $customer || !$customer->hasUser()) {
                $form->add('email', EmailType::class, [
                    'label' => 'form.email',
                    'translation_domain' => 'NucleosProfileBundle',
                    'constraints' => [
                        new Assert\NotBlank(),
                        new Assert\Email([
                            'mode' => Assert\Email::VALIDATION_MODE_STRICT,
                        ]),
                        new AssertUserWithSameEmailNotExists(),
                    ],
                    'help' => 'form.email.help',
                    'data' => $customer !== null ? $customer->getEmailCanonical() : '',
                ]);
            }

            if (null === $customer || !$customer->hasUser() || empty($customer->getFullName())) {
                $form->add('fullName', TextType::class, [
                    'label' => 'profile.fullName',
                    'constraints' => [
                        new Assert\NotBlank()
                    ],
                    'data' => $customer !== null ? $customer->getFullName() : '',
                ]);
            }

            $form->add('phoneNumber', PhoneNumberType::class, [
                'label' => 'form.checkout_address.telephone.label',
                'constraints' => [
                    new Assert\NotBlank(),
                    new AssertPhoneNumber(),
                ],
                'help' => 'form.checkout_address.telephone.help',
                'data' => $customer !== null ? $customer->getPhoneNumber() : '',
            ]);

            if (null === $customer || !$customer->hasUser()) {
                $form->add('legal', LegalType::class, [
                    'mapped' => false,
                ]);
            }
        });

        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event) {

            $form = $event->getForm();

            // guest checkout
            if ($form->has('email') && $form->get('email')->isValid()) {

                $email = $form->get('email')->getData();
                $emailCanonical = $this->canonicalizer->canonicalize($email);

                /** @var CustomerInterface|null */
                $customer = $this->customerRepository
                    ->findOneBy([
                        'emailCanonical' => $emailCanonical,
                    ]);

                // returning customer (without an account)
                if (null !== $customer) {
                    $phoneNumber = $form->get('phoneNumber')->getData();
                    $customer->setTelephone($phoneNumber);

                    // Mirrors the phoneNumber fix above (see git blame): this
                    // swaps in the *old* database row, discarding whatever
                    // fullName the data mapper had just written onto the
                    // in-memory Customer built for this checkout. Left
                    // uncopied, a row that never had a name (e.g. a web
                    // signup — RegistrationType's base form collects no
                    // name at all) stays nameless forever, even though
                    // fullName is a required field on this very form —
                    // and Zelty rejects the whole order push on an empty
                    // customer name.
                    if ($form->has('fullName')) {
                        $fullName = $form->get('fullName')->getData();
                        if (!empty($fullName)) {
                            // setFullName() isn't part of CustomerInterface,
                            // only our own entity; the repository always
                            // returns one in practice.
                            /** @var Customer $customer */
                            $customer->setFullName($fullName);
                        }
                    }

                    $event->setData($customer);
                // new customer
                } else {
                    $event->getData()->setEmailCanonical($emailCanonical);
                }
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
            'data_class' => Customer::class,
            // 'validation_groups' => ['sylius_customer_guest'],
        ));
    }
}
