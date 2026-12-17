<?php

namespace AppBundle\Validator;

use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\User;
use AppBundle\Validator\Constraints\GuestCustomerWithSameEmailExists as GuestCustomerWithSameEmailExistsConstraint;
use AppBundle\Validator\Constraints\GuestCustomerWithSameEmailExistsValidator;
use AppBundle\Security\Canonicalizer;
use Prophecy\PhpUnit\ProphecyTrait;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Symfony\Component\Validator\ConstraintValidatorInterface;

class GuestCustomerWithSameEmailExistsValidatorTest extends ConstraintValidatorTestCase
{
    use ProphecyTrait;

    private $customerRepository;

    public function setUp(): void
    {
        $this->customerRepository = $this->prophesize(RepositoryInterface::class);

        parent::setUp();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new GuestCustomerWithSameEmailExistsValidator(
            new Canonicalizer(),
            $this->customerRepository->reveal()
        );
    }

    public function testNoCustomerWithThatAddress()
    {
        $this->expectRepositoryToReturn(null);

        $this->validator->validate($this->createUser('dev@coopcycle.org'), $this->constraint());

        $this->assertNoViolation();
    }

    public function testGuestCustomerWithThatAddress()
    {
        $this->expectRepositoryToReturn($this->createGuestCustomer());

        $constraint = $this->constraint();
        $this->validator->validate($this->createUser('dev@coopcycle.org'), $constraint);

        $this->buildViolation($constraint->message)
            ->atPath('property.path.email')
            ->setCode(GuestCustomerWithSameEmailExistsConstraint::GUEST_CUSTOMER_WITH_SAME_EMAIL_EXISTS_ERROR)
            ->assertRaised();
    }

    /**
     * The registration path: Action/Register.php has already adopted the
     * guest's row by the time validation runs, so the lookup finds the very
     * Customer the user is attached to. Flagging that would break signup for
     * every returning guest.
     */
    public function testCustomerFoundIsTheUsersOwn()
    {
        $user = $this->createUser('dev@coopcycle.org');

        $this->expectRepositoryToReturn($user->getCustomer());

        $this->validator->validate($user, $this->constraint());

        $this->assertNoViolation();
    }

    /**
     * Somebody else's account. Nucleos' UniqueEntity(emailCanonical) reports
     * that one already -- raising here too would show the admin the same
     * problem twice.
     */
    public function testCustomerFoundBelongsToAnotherAccount()
    {
        $other = new Customer();
        $otherUser = new User();
        $otherUser->setCustomer($other);

        $this->expectRepositoryToReturn($other);

        $this->validator->validate($this->createUser('dev@coopcycle.org'), $this->constraint());

        $this->assertNoViolation();
    }

    public function testAddressIsMatchedCanonically()
    {
        $this->customerRepository
            ->findOneBy(['emailCanonical' => 'dev@coopcycle.org'])
            ->willReturn($this->createGuestCustomer())
            ->shouldBeCalled();

        $constraint = $this->constraint();
        $this->validator->validate($this->createUser('DEV@CoopCycle.ORG'), $constraint);

        $this->buildViolation($constraint->message)
            ->atPath('property.path.email')
            ->setCode(GuestCustomerWithSameEmailExistsConstraint::GUEST_CUSTOMER_WITH_SAME_EMAIL_EXISTS_ERROR)
            ->assertRaised();
    }

    public function testUserWithoutAnAddressYet()
    {
        $this->customerRepository->findOneBy(\Prophecy\Argument::any())->shouldNotBeCalled();

        $this->validator->validate(new User(), $this->constraint());

        $this->assertNoViolation();
    }

    // Auxiliary functions

    private function constraint(): GuestCustomerWithSameEmailExistsConstraint
    {
        return new GuestCustomerWithSameEmailExistsConstraint();
    }

    private function expectRepositoryToReturn(?Customer $customer): void
    {
        $this->customerRepository
            ->findOneBy(['emailCanonical' => 'dev@coopcycle.org'])
            ->willReturn($customer);
    }

    private function createUser(string $email): User
    {
        $user = new User();
        $user->setCustomer(new Customer());
        $user->setEmail($email);

        return $user;
    }

    private function createGuestCustomer(): Customer
    {
        $customer = new Customer();
        $customer->setEmail('dev@coopcycle.org');

        return $customer;
    }
}
