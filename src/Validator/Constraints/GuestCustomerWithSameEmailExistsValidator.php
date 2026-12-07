<?php

namespace AppBundle\Validator\Constraints;

use AppBundle\Entity\User;
use AppBundle\Sylius\Customer\CustomerInterface;
use Nucleos\UserBundle\Util\Canonicalizer;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class GuestCustomerWithSameEmailExistsValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Canonicalizer $canonicalizer,
        private readonly RepositoryInterface $customerRepository)
    {
    }

    public function validate($value, Constraint $constraint)
    {
        if (null === $value) {
            return;
        }

        if (!$value instanceof User) {
            throw new UnexpectedValueException($value, User::class);
        }

        $email = $value->getEmail();

        if (empty($email)) {
            return;
        }

        /** @var CustomerInterface|null $customer */
        $customer = $this->customerRepository->findOneBy([
            'emailCanonical' => $this->canonicalizer->canonicalize($email),
        ]);

        if (null === $customer) {
            return;
        }

        // The row is already ours. This is the registration path: by the time
        // Action/Register.php validates, it has adopted the guest's row (see
        // its "Reuse it instead of inserting a duplicate" comment), so the
        // lookup finds the very Customer we are attached to.
        if ($customer === $value->getCustomer()) {
            return;
        }

        // Somebody else's *account*. Nucleos' UniqueEntity(emailCanonical)
        // already reports that one against api_user -- staying quiet here
        // keeps the admin from seeing the same problem twice.
        if ($customer->hasUser()) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setCode(GuestCustomerWithSameEmailExists::GUEST_CUSTOMER_WITH_SAME_EMAIL_EXISTS_ERROR)
            ->atPath('email')
            ->addViolation();
    }
}
