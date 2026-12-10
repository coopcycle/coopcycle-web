<?php

namespace AppBundle\Security;

use AppBundle\Entity\Sylius\Customer;
use Doctrine\Persistence\ObjectManager;
use Nucleos\UserBundle\Model\UserInterface;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Doctrine\UserManager as DoctrineUserManager;

class UserManager implements UserManagerInterface
{
    private $decorated;

    public function __construct(
        DoctrineUserManager $decorated,
        private ObjectManager $objectManager,
        private Canonicalizer $canonicalizer
    ) {
        $this->decorated = $decorated;
    }

    /**
     * {@inheritdoc}
     */
    public function createUser(): UserInterface
    {
        $user = $this->decorated->createUser();

        $user->setCustomer(new Customer());

        return $user;
    }

    /**
     * Keeps the customer's emailCanonical in step with its e-mail.
     *
     * This used to be updateCanonicalFields(), part of the nucleos UserManager
     * interface. nucleos 3 dropped both the method and the canonical fields on
     * the user, which now lowercases its own username and e-mail in the
     * setters. Sylius' Customer still has an emailCanonical, so the half of
     * the job that concerns the customer stays, under a name that says what it
     * actually does.
     */
    public function updateCustomerEmailCanonical(UserInterface $user): void
    {
        $customer = $user->getCustomer();

        if (null !== $customer) {
            $customer->setEmailCanonical($this->canonicalizer->canonicalize($customer->getEmail()));
        }
    }

    /**
     * @param string $role
     * @return array
     */
    public function findUsersByRole($role)
    {
        $qb = $this->objectManager->getRepository($this->decorated->getClass())
            ->createQueryBuilder('u')
            ->where('u.roles LIKE :roles')
            ->setParameter('roles', sprintf('%%%s%%', $role));

        return $qb->getQuery()->getResult();
    }

    /**
     * @param string[] $roles
     * @return array
     */
    public function findUsersByRoles($roles)
    {
        if (empty($roles)) {
            return [];
        }

        $qb = $this->objectManager->getRepository($this->decorated->getClass())
            ->createQueryBuilder('u');

        $orX = $qb->expr()->orX();

        foreach ($roles as $i => $role) {
            $orX->add($qb->expr()->like('u.roles', ":role_$i"));
            $qb->setParameter("role_$i", sprintf('%%%s%%', $role));
        }

        return $qb->andWhere($orX)
            ->getQuery()
            ->getResult();
    }

    public function deleteUser(UserInterface $user): void
    {
        $anonymousEmail = sprintf('anon%s@coopcycle.org', bin2hex(random_bytes(8)));

        $user->setEmail($anonymousEmail);
        $user->setUsername(sprintf('anon_%s', bin2hex(random_bytes(8))));
        $user->setEnabled(false);

        $customer = $user->getCustomer();
        if (null !== $customer) {
            $customer->setEmail($anonymousEmail);
            $customer->setEmailCanonical($anonymousEmail);
            $customer->setFullName('');
            $customer->setPhoneNumber('');
        }

        $this->objectManager->flush();
    }

    public function getClass(): string
    {
        return $this->decorated->getClass();
    }

    public function findUserBy(array $criteria): ?UserInterface
    {
        return $this->decorated->findUserBy($criteria);
    }

    public function findUsers(): array
    {
        return $this->decorated->findUsers();
    }

    public function reloadUser(UserInterface $user): void
    {
        $this->decorated->reloadUser($user);
    }

    public function updateUser(UserInterface $user, bool $andFlush = true): void
    {
        // Still *BEFORE* the decorated manager, which flushes.
        $this->updateCustomerEmailCanonical($user);

        $this->decorated->updateUser($user, $andFlush);
    }

    public function findUserByUsername(string $username): ?UserInterface
    {
        return $this->decorated->findUserByUsername($username);
    }

    public function findUserByEmail(string $email): ?UserInterface
    {
        return $this->decorated->findUserByEmail($email);
    }

    public function findUserByUsernameOrEmail(string $usernameOrEmail): ?UserInterface
    {
        $user = $this->decorated->findUserByEmail($usernameOrEmail);

        if (null === $user) {
            $user = $this->decorated->findUserByUsername($usernameOrEmail);
        }

        return $user;
    }

    public function findUserByConfirmationToken(string $token): ?UserInterface
    {
        return $this->decorated->findUserByConfirmationToken($token);
    }

    public function updatePassword(UserInterface $user): void
    {
        $this->decorated->updatePassword($user);
    }
}
