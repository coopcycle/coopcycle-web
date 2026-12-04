<?php

declare(strict_types=1);

namespace AppBundle\Security;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A contractor only sees its own requests: the ApiApp it calls us with
 * belongs to the store its Contractor is attached to.
 */
class SubcontractRequestVoter extends Voter
{
    public const VIEW = 'view';

    public function __construct(private TokenStoreExtractor $storeExtractor)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof SubcontractRequest;
    }

    /**
     * @param SubcontractRequest $subject
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $store = $this->storeExtractor->extractStore();

        return !is_null($store) && $subject->getContractor()->getStore() === $store;
    }
}
