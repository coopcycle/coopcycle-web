<?php

namespace AppBundle\Validator;

use AppBundle\Entity\User;
use AppBundle\Entity\Restaurant;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\Order;
use AppBundle\LoopEat\Client as LoopEatClient;
use AppBundle\LoopEat\Context as LoopeatContext;
use AppBundle\LoopEat\GuestCheckoutAwareAdapter as LoopEatAdapter;
use AppBundle\Utils\PriceFormatter;
use AppBundle\Validator\Constraints\LoopEatOrder as LoopEatOrderConstraint;
use AppBundle\Validator\Constraints\LoopEatOrderValidator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Symfony\Component\Validator\ConstraintValidatorInterface;

class LoopEatOrderValidatorTest extends ConstraintValidatorTestCase
{
    use ProphecyTrait;

    protected $loopeatClient;

    public function setUp(): void
    {
        $this->loopeatContext = new LoopeatContext();
        $this->loopeatContext->name = 'Acme';

        $this->loopeatClient = $this->prophesize(LoopEatClient::class);
        $this->priceFormatter = $this->prophesize(PriceFormatter::class);
        $this->session = $this->prophesize(SessionInterface::class);

        $this->priceFormatter->formatWithSymbol(Argument::type('int'))
            ->will(fn ($args) => sprintf('%d €', $args[0] / 100));

        parent::setUp();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new LoopEatOrderValidator(
            $this->loopeatClient->reveal(),
            $this->loopeatContext,
            $this->priceFormatter->reveal(),
            new NullLogger()
        );
    }

    public function testDoesNothingWhenLoopeatDisabled()
    {
        $customer = new Customer();

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(false);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(3);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->willReturn(['loopeatBalance' => 2]);

        $constraint = new LoopEatOrderConstraint();

        $this->validator->validate($order->reveal(), $constraint);

        $this->assertNoViolation();
    }

    public function testInsufficientBalance()
    {
        $user = new User();

        $customer = new Customer();
        $customer->setUser($user);
        $customer->setLoopeatAccessToken('acce55');
        $customer->setLoopeatRefreshToken('refre5h');

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(3);
        $order
            ->getRequiredAmountForLoopeat()
            ->willReturn(1200);
        $order
            ->getReturnsAmountForLoopeat()
            ->willReturn(0);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->willReturn(['credits_count_cents' => 1000]);

        $constraint = new LoopEatOrderConstraint();
        $violations = $this->validator->validate($order->reveal(), $constraint);

        $this->buildViolation($constraint->insufficientBalance)
            ->atPath('property.path.reusablePackagingEnabled')
            ->setParameter('%name%', 'Acme')
            ->setParameter('%amount%', '2 €')
            ->assertRaised();
    }

    public function testReusablePackagingQuantityEqualsZero()
    {
        $user = new User();

        $customer = new Customer();
        $customer->setUser($user);

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(0);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->shouldNotBeCalled();

        $constraint = new LoopEatOrderConstraint();
        $violations = $this->validator->validate($order->reveal(), $constraint);

        $this->buildViolation($constraint->insufficientQuantity)
            ->atPath('property.path.reusablePackagingEnabled')
            ->assertRaised();
    }

    public function testInsufficientBalanceWithReturns()
    {
        $user = new User();

        $customer = new Customer();
        $customer->setUser($user);
        $customer->setLoopeatAccessToken('acce55');
        $customer->setLoopeatRefreshToken('refre5h');

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(4);
        $order
            ->getRequiredAmountForLoopeat()
            ->willReturn(1500);
        $order
            ->getReturnsAmountForLoopeat()
            ->willReturn(500);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->willReturn(['credits_count_cents' => 500]);

        $constraint = new LoopEatOrderConstraint();
        $violations = $this->validator->validate($order->reveal(), $constraint);

        $this->buildViolation($constraint->insufficientBalance)
            ->atPath('property.path.reusablePackagingEnabled')
            ->setParameter('%name%', 'Acme')
            ->setParameter('%amount%', '5 €')
            ->assertRaised();
    }

    public function testValid()
    {
        $user = new User();

        $customer = new Customer();
        $customer->setUser($user);
        $customer->setLoopeatAccessToken('acce55');
        $customer->setLoopeatRefreshToken('refre5h');

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(3);
        $order
            ->getRequiredAmountForLoopeat()
            ->willReturn(1000);
        $order
            ->getReturnsAmountForLoopeat()
            ->willReturn(0);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->willReturn(['credits_count_cents' => 1000]);

        $constraint = new LoopEatOrderConstraint();
        $violations = $this->validator->validate($order->reveal(), $constraint);

        $this->assertNoViolation();
    }

    public function testAccountNotConnected()
    {
        $user = new User();

        // No LoopEat credentials on the customer
        $customer = new Customer();
        $customer->setUser($user);

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(3);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->shouldNotBeCalled();

        $constraint = new LoopEatOrderConstraint();
        $this->validator->validate($order->reveal(), $constraint);

        $this->buildViolation($constraint->accountNotConnected)
            ->atPath('property.path.reusablePackagingEnabled')
            ->setParameter('%name%', 'Acme')
            ->assertRaised();
    }

    public function testMandatoryButReusablePackagingDisabled()
    {
        $user = new User();

        $customer = new Customer();
        $customer->setUser($user);

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);
        $restaurant->setLoopeatMandatory(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(false);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->shouldNotBeCalled();

        $constraint = new LoopEatOrderConstraint();
        $this->validator->validate($order->reveal(), $constraint);

        // Mandatory: the checkbox is disabled, so the violation must target the root
        // form (not the field) to actually block the checkout.
        $this->buildViolation($constraint->mandatory)
            ->atPath('property.path')
            ->setParameter('%name%', 'Acme')
            ->assertRaised();
    }

    public function testMandatoryAndAccountNotConnected()
    {
        $user = new User();

        // No LoopEat credentials on the customer
        $customer = new Customer();
        $customer->setUser($user);

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);
        $restaurant->setLoopeatMandatory(true);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->getReusablePackagingQuantity()
            ->willReturn(3);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(true);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->shouldNotBeCalled();

        $constraint = new LoopEatOrderConstraint();
        $this->validator->validate($order->reveal(), $constraint);

        // Mandatory: violation on the root form so it blocks despite the disabled checkbox.
        $this->buildViolation($constraint->accountNotConnected)
            ->atPath('property.path')
            ->setParameter('%name%', 'Acme')
            ->assertRaised();
    }

    public function testNotMandatoryAndReusablePackagingDisabled()
    {
        $customer = new Customer();

        $restaurant = new Restaurant();
        $restaurant->setLoopeatEnabled(true);
        $restaurant->setLoopeatMandatory(false);

        $order = $this->prophesize(Order::class);
        $order
            ->getRestaurant()
            ->willReturn($restaurant);
        $order
            ->getCustomer()
            ->willReturn($customer);
        $order
            ->isReusablePackagingEnabled()
            ->willReturn(false);

        $this->loopeatClient
            ->currentCustomer(Argument::type(LoopEatAdapter::class))
            ->shouldNotBeCalled();

        $constraint = new LoopEatOrderConstraint();
        $this->validator->validate($order->reveal(), $constraint);

        $this->assertNoViolation();
    }
}
