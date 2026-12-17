<?php

namespace AppBundle\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

/**
 * Guards the one email collision nothing else catches.
 *
 * Nucleos puts UniqueEntity(emailCanonical) on the User, but that only ever
 * queries api_user. A guest who checked out without an account has a
 * sylius_customer row and no api_user row at all, so handing their address to
 * an existing user sails through validation -- and then dies at flush time on
 * sylius_customer's unique index (UNIQ_7E82D5E6E7927C74 / UNIQ_7E82D5E6A0D96FBF),
 * because User::setEmail() and UserManager::updateCanonicalFields() copy the
 * address down onto the Customer.
 *
 * A class constraint rather than a field one: deciding whether the colliding
 * row is somebody else's needs the whole User, not just the string.
 */
#[\Attribute]
class GuestCustomerWithSameEmailExists extends Constraint
{
    const GUEST_CUSTOMER_WITH_SAME_EMAIL_EXISTS_ERROR = '0a3c1f5e-9d2b-4c7a-8e61-3f0b5d8a2c94';

    public $message = 'user.edit.email.guest_customer_exists';

    public function validatedBy(): string
    {
        return get_class($this).'Validator';
    }

    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }
}
