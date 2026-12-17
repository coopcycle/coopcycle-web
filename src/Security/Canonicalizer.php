<?php

namespace AppBundle\Security;

/**
 * Lowercases a username or an e-mail for lookups.
 *
 * nucleos/user-bundle 3 removed its own Canonicalizer along with the canonical
 * fields on the User, and lowercases username and e-mail inside the setters
 * instead. Sylius' Customer still has an emailCanonical of its own, though, and
 * the decoupled Sylius components ship no canonicalizer to fill it, so we keep
 * one here for that field.
 *
 * strtolower(), not mb_strtolower(), on purpose: it is what
 * Nucleos\UserBundle\Model\User::setEmail() now applies to the user's own
 * address, and a Customer whose emailCanonical disagreed with the user's email
 * would not be found by the checkout lookups that compare them.
 */
final class Canonicalizer
{
    public function canonicalize(?string $string): string
    {
        if (null === $string) {
            return '';
        }

        return strtolower($string);
    }
}
