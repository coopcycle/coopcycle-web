<?php

namespace Tests\AppBundle\MessageHandler\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\OrderRepository;
use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use AppBundle\Integration\Zelty\ZeltyOrderRejectedException;
use AppBundle\Message\Zelty\PushOrder;
use AppBundle\MessageHandler\Zelty\PushOrderHandler;
use AppBundle\Entity\Sylius\Order;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;

class PushOrderHandlerTest extends TestCase
{
    use ProphecyTrait;

    private $zeltyClient;
    private $orderRepository;
    private $deliveryFeeDish;
    private PushOrderHandler $handler;

    public function setUp(): void
    {
        $this->zeltyClient = $this->prophesize(ZeltyClient::class);
        $this->orderRepository = $this->prophesize(OrderRepository::class);
        $this->deliveryFeeDish = $this->prophesize(ZeltyDeliveryFeeDish::class);

        $this->handler = new PushOrderHandler(
            $this->zeltyClient->reveal(),
            $this->orderRepository->reveal(),
            $this->prophesize(EntityManagerInterface::class)->reveal(),
            $this->deliveryFeeDish->reveal(),
            new NullLogger()
        );
    }

    private function givenOrderWithoutPush(LocalBusiness $restaurant)
    {
        $order = $this->prophesize(Order::class);
        $order->getId()->willReturn(302246);
        $order->getRestaurant()->willReturn($restaurant);
        $order->getItemsTotal()->willReturn(1000);
        $order->getAdjustmentsTotal(Argument::any())->willReturn(250);

        $this->orderRepository->find(1)->willReturn($order->reveal());
        $this->zeltyClient->setRestaurant($restaurant)->shouldBeCalled();

        return $order;
    }

    public static function rejection(string $errors): ZeltyOrderRejectedException
    {
        return new ZeltyOrderRejectedException(
            sprintf('{"errors":%s,"errno":71,"errmsg":"Erreurs de validation"}', $errors)
        );
    }

    private function givenOrder(LocalBusiness $restaurant): void
    {
        $order = $this->prophesize(Order::class);
        $order->getRestaurant()->willReturn($restaurant);
        $order->getItemsTotal()->willReturn(1000);
        $order->getAdjustmentsTotal(\Prophecy\Argument::any())->willReturn(250);
        $order->setZeltyOrderId(\Prophecy\Argument::any())->shouldBeCalled();

        $this->orderRepository->find(1)->willReturn($order->reveal());
        $this->zeltyClient->setRestaurant($restaurant)->shouldBeCalled();
        $this->zeltyClient->pushToZelty($order->reveal())->willReturn(4242);
    }

    public function testPaymentIsRecordedUnderTheDefaultMethod()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);

        $this->givenOrder($restaurant);

        $this->zeltyClient->addTransaction(4242, 1250, 'CB')->shouldBeCalledTimes(1);

        $this->handler->__invoke(new PushOrder(1));
    }

    public function testPaymentIsRecordedUnderTheConfiguredMethod()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyTransactionMethod('Ticket restaurant');

        $this->givenOrder($restaurant);

        $this->zeltyClient->addTransaction(4242, 1250, 'Ticket restaurant')->shouldBeCalledTimes(1);

        $this->handler->__invoke(new PushOrder(1));
    }

    public function testAnEmptyMethodFallsBackToTheDefault()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyTransactionMethod('');

        $this->givenOrder($restaurant);

        $this->zeltyClient->addTransaction(4242, 1250, 'CB')->shouldBeCalledTimes(1);

        $this->handler->__invoke(new PushOrder(1));
    }

    /**
     * The order's own dishes resolve, but the delivery fee dish has been
     * deleted on the Zelty side. Make a new one and push again, rather than
     * losing the order to a rejection nobody sees.
     */
    public function testARejectedDeliveryFeeDishIsRecreatedAndThePushRetried()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyDeliveryFeeDishId(2216577);

        $order = $this->givenOrderWithoutPush($restaurant);

        $this->deliveryFeeDish->exists($restaurant)->willReturn(false);
        $this->deliveryFeeDish->create($restaurant)->will(function () use ($restaurant) {
            $restaurant->setZeltyDeliveryFeeDishId(9999);

            return 9999;
        })->shouldBeCalledTimes(1);

        $attempt = 0;
        $this->zeltyClient->pushToZelty($order->reveal())->will(function () use (&$attempt) {
            if (++$attempt === 1) {
                throw PushOrderHandlerTest::rejection('{"items[2]":"Cannot find dish...","total":"Does not match calculated total: 3500"}');
            }

            return 4242;
        })->shouldBeCalledTimes(2);

        $order->setZeltyOrderId(4242)->shouldBeCalled();
        $this->zeltyClient->addTransaction(4242, 1250, 'CB')->shouldBeCalledTimes(1);

        $this->handler->__invoke(new PushOrder(1));

        $this->assertSame(9999, $restaurant->getZeltyDeliveryFeeDishId());
    }

    /**
     * Zelty does not say which line it choked on. When the fee dish is still
     * there, the unknown dish is a real catalog product and replacing the fee
     * dish would not help.
     */
    public function testAnUnknownDishIsRethrownWhenTheFeeDishIsStillThere()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyDeliveryFeeDishId(2190541);

        $order = $this->givenOrderWithoutPush($restaurant);

        $this->deliveryFeeDish->exists($restaurant)->willReturn(true);
        $this->deliveryFeeDish->create(Argument::any())->shouldNotBeCalled();

        $this->zeltyClient->pushToZelty($order->reveal())
            ->willThrow(self::rejection('{"items[1]":"Cannot find dish..."}'))
            ->shouldBeCalledTimes(1);

        $order->setZeltyOrderId(Argument::any())->shouldNotBeCalled();

        $this->expectException(ZeltyOrderRejectedException::class);

        $this->handler->__invoke(new PushOrder(1));
    }

    public function testARejectionThatIsNotAboutADishIsLeftAlone()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyDeliveryFeeDishId(2190541);

        $order = $this->givenOrderWithoutPush($restaurant);

        // Not even worth asking Zelty what it holds.
        $this->deliveryFeeDish->exists(Argument::any())->shouldNotBeCalled();
        $this->deliveryFeeDish->create(Argument::any())->shouldNotBeCalled();

        $this->zeltyClient->pushToZelty($order->reveal())
            ->willThrow(self::rejection('{"customer":"Missing name"}'))
            ->shouldBeCalledTimes(1);

        $this->expectException(ZeltyOrderRejectedException::class);

        $this->handler->__invoke(new PushOrder(1));
    }

    /**
     * The retry gets exactly one shot: if it fails too, the exception escapes
     * to Messenger instead of looping on dish creation.
     */
    public function testTheRetryIsNotItselfRetried()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyDeliveryFeeDishId(2216577);

        $order = $this->givenOrderWithoutPush($restaurant);

        $this->deliveryFeeDish->exists($restaurant)->willReturn(false);
        $this->deliveryFeeDish->create($restaurant)->willReturn(9999)->shouldBeCalledTimes(1);

        $this->zeltyClient->pushToZelty($order->reveal())
            ->willThrow(self::rejection('{"items[2]":"Cannot find dish..."}'))
            ->shouldBeCalledTimes(2);

        $this->expectException(ZeltyOrderRejectedException::class);

        $this->handler->__invoke(new PushOrder(1));
    }

    /**
     * Zelty being unreachable while we check means we cannot tell whether the
     * fee dish is the culprit. The rejection is still the real failure, and
     * the more useful one to report.
     */
    public function testTheOriginalRejectionSurvivesAFailedCheck()
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyOrdersEnabled(true);
        $restaurant->setZeltyDeliveryFeeDishId(2216577);

        $order = $this->givenOrderWithoutPush($restaurant);

        $this->deliveryFeeDish->exists($restaurant)->willThrow(
            new class('timeout') extends \RuntimeException implements HttpClientExceptionInterface {}
        );
        $this->deliveryFeeDish->create(Argument::any())->shouldNotBeCalled();

        $this->zeltyClient->pushToZelty($order->reveal())
            ->willThrow(self::rejection('{"items[2]":"Cannot find dish..."}'))
            ->shouldBeCalledTimes(1);

        $this->expectException(ZeltyOrderRejectedException::class);

        $this->handler->__invoke(new PushOrder(1));
    }
}
