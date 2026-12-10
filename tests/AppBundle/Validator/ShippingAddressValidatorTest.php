<?php

namespace AppBundle\Validator;

use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Address;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\LocalBusiness\FulfillmentMethod;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Vendor;
use AppBundle\Entity\LocalBusiness\DayOfWeekDeliveryPerimeterExpression;
use AppBundle\Service\RoutingInterface;
use AppBundle\Utils\DateUtils;
use AppBundle\Utils\PriceFormatter;
use AppBundle\Utils\ValidationUtils;
use AppBundle\Validator\Constraints\ShippingAddress as ShippingAddressConstraint;
use AppBundle\Validator\Constraints\ShippingAddressValidator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Symfony\Component\Validator\ConstraintValidatorInterface;

class ShippingAddressValidatorTest extends ConstraintValidatorTestCase
{
    use ProphecyTrait;

    protected $routing;

    public function setUp(): void
    {
        $this->routing = $this->prophesize(RoutingInterface::class);

        parent::setUp();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new ShippingAddressValidator(
            $this->routing->reveal(),
            new ExpressionLanguage()
        );
    }

    private function prophesizeGetRawResponse(GeoCoordinates $origin, GeoCoordinates $destination, $distance, $duration)
    {
        $this->routing
            ->getDistance($origin, $destination)
            ->willReturn($distance);

        $this->routing
            ->getDuration($origin, $destination)
            ->willReturn($duration);
    }

    private function createAddressProphecy(GeoCoordinates $coords)
    {
        $address = $this->prophesize(Address::class);

        $address
            ->getStreetAddress()
            ->willReturn('1, Rue de Rovoli, Paris, France');

        $address
            ->getGeo()
            ->willReturn($coords);

        return $address;
    }

    private function createAddress(GeoCoordinates $coords)
    {
        $address = new Address();

        $address
            ->setStreetAddress('1, Rue de Rovoli, Paris, France');

        $address
            ->setGeo($coords);

        return $address;
    }

    private function createRestaurantProphecy(
        Address $address,
        $minimumCartAmount,
        $maxDistanceExpression,
        $canDeliver)
    {
        $restaurant = $this->prophesize(LocalBusiness::class);

        $restaurant
            ->getAddress()
            ->willReturn($address);

        $fulfillmentMethod = new FulfillmentMethod();
        $fulfillmentMethod->setMinimumAmount($minimumCartAmount);

        $restaurant
            ->getDeliveryPerimeterExpression()
            ->willReturn($maxDistanceExpression);
        $restaurant
            ->canDeliverAddress(Argument::any(), Argument::any(), Argument::any())
            ->willReturn($canDeliver);
        $restaurant
            ->getOpeningHoursBehavior()
            ->willReturn('asap');
        $restaurant
            ->getFulfillmentMethod(Argument::type('string'))
            ->willReturn($fulfillmentMethod);

        return $restaurant;
    }

    private function createOrderProphecy(LocalBusiness $restaurant, ?Address $shippingAddress, $takeaway = false)
    {
        $order = $this->prophesize(Order::class);

        $order
            ->getId()
            ->willReturn(null);

        $order
            ->getRestaurant()
            ->willReturn($restaurant);

        $order
            ->getVendorConditions()
            ->willReturn($restaurant);

        $order
            ->getPickupAddress()
            ->willReturn($restaurant->getAddress());

        $order
            ->hasVendor()
            ->willReturn(true);

        $order
            ->getShippingAddress()
            ->willReturn($shippingAddress);

        $order
            ->isTakeaway()
            ->willReturn($takeaway);

        $order
            ->getFulfillmentMethod()
            ->willReturn($takeaway ? 'collection' : 'delivery');

        $order->isBusiness()
            ->willReturn(false);

        return $order;
    }

    public function testDistanceValidation()
    {
        $shippingAddressCoords = new GeoCoordinates();
        $restaurantAddressCoords = new GeoCoordinates();

        $shippingAddress = $this->createAddress($shippingAddressCoords);
        $restaurantAddress = $this->createAddressProphecy($restaurantAddressCoords);

        $restaurant = $this->createRestaurantProphecy(
            $restaurantAddress->reveal(),
            $minimumCartAmount = 2000,
            $maxDistanceExpression = 'distance < 3000',
            $canDeliver = false
        );

        $order = $this->createOrderProphecy(
            $restaurant->reveal(),
            $shippingAddress
        );

        $shippingTimeRange =
            DateUtils::dateTimeToTsRange(new \DateTime('+1 hour'), 5);

        $order
            ->getShippingTimeRange()
            ->willReturn($shippingTimeRange);
        $order
            ->getItemsTotal()
            ->willReturn(2500);
        $order
            ->containsDisabledProduct()
            ->willReturn(false);

        $this->prophesizeGetRawResponse(
            $restaurantAddressCoords,
            $shippingAddressCoords,
            $distance = 3500,
            $duration = 300
        );

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $violations = $this->validator->validate($shippingAddress, $constraint);

        $this->buildViolation($constraint->addressTooFarMessage)
            ->atPath('property.path')
            ->setCode(ShippingAddressConstraint::ADDRESS_TOO_FAR)
            ->assertRaised();
    }

    public function testOrderWithMissingShippingAddress()
    {
        $restaurantAddressCoords = new GeoCoordinates();
        $restaurantAddress = $this->createAddressProphecy($restaurantAddressCoords);

        $restaurant = $this->createRestaurantProphecy(
            $restaurantAddress->reveal(),
            $minimumCartAmount = 2000,
            $maxDistanceExpression = 'distance < 3000',
            $canDeliver = true
        );

        $order = $this->createOrderProphecy(
            $restaurant->reveal(),
            null
        );

        $shippingTimeRange =
            DateUtils::dateTimeToTsRange(new \DateTime('+1 hour'), 5);

        $order
            ->getShippingTimeRange()
            ->willReturn($shippingTimeRange);
        $order
            ->getItemsTotal()
            ->willReturn(2500);
        $order
            ->containsDisabledProduct()
            ->willReturn(false);

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $violations = $this->validator->validate(null, $constraint);

        $this->buildViolation($constraint->addressNotSetMessage)
            ->atPath('property.path')
            ->setCode(ShippingAddressConstraint::ADDRESS_NOT_SET)
            ->assertRaised();
    }

    public function testTakeawayOrderWithMissingShippingAddressIsValid()
    {
        $restaurantAddressCoords = new GeoCoordinates();
        $restaurantAddress = $this->createAddressProphecy($restaurantAddressCoords);

        $restaurant = $this->createRestaurantProphecy(
            $restaurantAddress->reveal(),
            $minimumCartAmount = 2000,
            $maxDistanceExpression = 'distance < 3000',
            $canDeliver = true
        );

        $order = $this->createOrderProphecy(
            $restaurant->reveal(),
            null,
            true
        );

        $shippingTimeRange =
            DateUtils::dateTimeToTsRange(new \DateTime('+1 hour'), 5);

        $order
            ->getShippingTimeRange()
            ->willReturn($shippingTimeRange);
        $order
            ->getItemsTotal()
            ->willReturn(2500);
        $order
            ->containsDisabledProduct()
            ->willReturn(false);

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $violations = $this->validator->validate(null, $constraint);

        $this->assertNoViolation();
    }

    public function testOrderWithItemsTotalZeroIsValid()
    {
        $shippingAddressCoords = new GeoCoordinates();
        $restaurantAddressCoords = new GeoCoordinates();

        $shippingAddress = $this->createAddress($shippingAddressCoords);
        $restaurantAddress = $this->createAddressProphecy($restaurantAddressCoords);

        $restaurant = $this->createRestaurantProphecy(
            $restaurantAddress->reveal(),
            $minimumCartAmount = 2000,
            $maxDistanceExpression = 'distance < 3000',
            $canDeliver = true
        );

        $order = $this->createOrderProphecy(
            $restaurant->reveal(),
            $shippingAddress
        );

        $shippingTimeRange =
            DateUtils::dateTimeToTsRange(new \DateTime('+1 hour'), 5);

        $order
            ->getShippingTimeRange()
            ->willReturn($shippingTimeRange);
        $order
            ->getItemsTotal()
            ->willReturn(0);
        $order
            ->containsDisabledProduct()
            ->willReturn(false);

        $this->prophesizeGetRawResponse(
            $restaurantAddressCoords,
            $shippingAddressCoords,
            $maxDistanceExpression = 'distance < 1500',
            $duration = 300
        );

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $violations = $this->validator->validate(null, $constraint);

        $this->assertNoViolation();
    }

    public function testOrderInBusinessContextIsValid()
    {
        $shippingAddressCoords = new GeoCoordinates();
        $restaurantAddressCoords = new GeoCoordinates();

        $shippingAddress = $this->createAddress($shippingAddressCoords);
        $restaurantAddress = $this->createAddressProphecy($restaurantAddressCoords);

        $restaurant = $this->createRestaurantProphecy(
            $restaurantAddress->reveal(),
            $minimumCartAmount = 2000,
            $maxDistanceExpression = 'distance < 3000',
            $canDeliver = true
        );

        $order = $this->createOrderProphecy(
            $restaurant->reveal(),
            $shippingAddress
        );

        $shippingTimeRange =
            DateUtils::dateTimeToTsRange(new \DateTime('+1 hour'), 5);

        $order
            ->getShippingTimeRange()
            ->willReturn($shippingTimeRange);
        $order
            ->getItemsTotal()
            ->willReturn(2500);
        $order
            ->containsDisabledProduct()
            ->willReturn(false);

        $order->isBusiness()
            ->willReturn(true);

        $this->prophesizeGetRawResponse(
            $restaurantAddressCoords,
            $shippingAddressCoords,
            $maxDistanceExpression = 'distance < 1500',
            $duration = 300
        );

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $violations = $this->validator->validate($shippingAddress, $constraint);

        $this->assertNoViolation();

        $this->routing
            ->getDistance(Argument::type(GeoCoordinates::class), Argument::type(GeoCoordinates::class))
            ->shouldNotHaveBeenCalled();

        $this->routing
            ->getDuration(Argument::type(GeoCoordinates::class), Argument::type(GeoCoordinates::class))
            ->shouldNotHaveBeenCalled();
    }

    private function createRestaurantWithDayOfWeekExpression(
        Address $address,
        string $defaultExpression,
        string $daysOfWeek,
        string $dayExpression
    ): LocalBusiness {
        $restaurant = new LocalBusiness();
        $restaurant->setAddress($address);
        $restaurant->setDeliveryPerimeterExpression($defaultExpression);

        $entry = new DayOfWeekDeliveryPerimeterExpression();
        $entry->setDaysOfWeek($daysOfWeek);
        $entry->setExpression($dayExpression);
        $restaurant->addDayOfWeekDeliveryPerimeterExpression($entry);

        return $restaurant;
    }

    public function testAddressTooFarWithDayOfWeekRestrictedZone()
    {
        $shippingAddressCoords  = new GeoCoordinates();
        $restaurantAddressCoords = new GeoCoordinates();

        $restaurantAddress = $this->createAddress($restaurantAddressCoords);
        $shippingAddress   = $this->createAddress($shippingAddressCoords);

        // Default allows up to 3000 m, but every day of the week restricts to 1000 m
        $restaurant = $this->createRestaurantWithDayOfWeekExpression(
            $restaurantAddress,
            'distance < 3000',
            'Mo,Tu,We,Th,Fr,Sa,Su',
            'distance < 1000'
        );

        $order = $this->prophesize(Order::class);
        $order->getId()->willReturn(null);
        $order->hasVendor()->willReturn(true);
        $order->isTakeaway()->willReturn(false);
        $order->isBusiness()->willReturn(false);
        $order->getItemsTotal()->willReturn(2500);
        $order->getShippingAddress()->willReturn($shippingAddress);
        $order->getPickupAddress()->willReturn($restaurantAddress);
        $order->getVendorConditions()->willReturn($restaurant);

        $this->routing
            ->getDistance($restaurantAddressCoords, $shippingAddressCoords)
            ->willReturn(1500);

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $this->validator->validate($shippingAddress, $constraint);

        $this->buildViolation($constraint->addressTooFarMessage)
            ->atPath('property.path')
            ->setCode(ShippingAddressConstraint::ADDRESS_TOO_FAR)
            ->assertRaised();
    }

    public function testAddressWithinDayOfWeekExtendedZone()
    {
        $shippingAddressCoords  = new GeoCoordinates();
        $restaurantAddressCoords = new GeoCoordinates();

        $restaurantAddress = $this->createAddress($restaurantAddressCoords);
        $shippingAddress   = $this->createAddress($shippingAddressCoords);

        // Default restricts to 3000 m, but every day of the week extends to 5000 m
        $restaurant = $this->createRestaurantWithDayOfWeekExpression(
            $restaurantAddress,
            'distance < 3000',
            'Mo,Tu,We,Th,Fr,Sa,Su',
            'distance < 5000'
        );

        $order = $this->prophesize(Order::class);
        $order->getId()->willReturn(null);
        $order->hasVendor()->willReturn(true);
        $order->isTakeaway()->willReturn(false);
        $order->isBusiness()->willReturn(false);
        $order->getItemsTotal()->willReturn(2500);
        $order->getShippingAddress()->willReturn($shippingAddress);
        $order->getPickupAddress()->willReturn($restaurantAddress);
        $order->getVendorConditions()->willReturn($restaurant);

        $this->routing
            ->getDistance($restaurantAddressCoords, $shippingAddressCoords)
            ->willReturn(4000);

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $this->validator->validate($shippingAddress, $constraint);

        $this->assertNoViolation();
    }

    public function testOrderIsValid()
    {
        $shippingAddressCoords = new GeoCoordinates();
        $restaurantAddressCoords = new GeoCoordinates();

        $shippingAddress = $this->createAddress($shippingAddressCoords);
        $restaurantAddress = $this->createAddressProphecy($restaurantAddressCoords);

        $restaurant = $this->createRestaurantProphecy(
            $restaurantAddress->reveal(),
            $minimumCartAmount = 2000,
            $maxDistanceExpression = 'distance < 3000',
            $canDeliver = true
        );

        $order = $this->createOrderProphecy(
            $restaurant->reveal(),
            $shippingAddress
        );

        $shippingTimeRange =
            DateUtils::dateTimeToTsRange(new \DateTime('+1 hour'), 5);

        $order
            ->getShippingTimeRange()
            ->willReturn($shippingTimeRange);
        $order
            ->getItemsTotal()
            ->willReturn(2500);
        $order
            ->containsDisabledProduct()
            ->willReturn(false);

        $this->prophesizeGetRawResponse(
            $restaurantAddressCoords,
            $shippingAddressCoords,
            $maxDistanceExpression = 'distance < 1500',
            $duration = 300
        );

        $this->setObject($order->reveal());

        $constraint = new ShippingAddressConstraint();
        $violations = $this->validator->validate($shippingAddress, $constraint);

        $this->assertNoViolation();
    }
}
