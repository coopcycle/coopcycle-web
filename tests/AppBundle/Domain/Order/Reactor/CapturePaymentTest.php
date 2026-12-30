<?php

namespace Tests\AppBundle\MessageHandler\Order;

use AppBundle\Domain\Order\Event\OrderCancelled;
use AppBundle\Domain\Order\Event\OrderFulfilled;
use AppBundle\MessageHandler\Order\CapturePayment;
use AppBundle\Entity\Sylius\Payment;
use AppBundle\Payment\Gateway;
use AppBundle\Payment\GatewayResolver;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Service\StripeManager;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Argument;
use Psr\Log\NullLogger;
use SM\Factory\FactoryInterface as StateMachineFactoryInterface;
use SM\StateMachine\StateMachineInterface;
use Sylius\Component\Payment\PaymentTransitions;
use Sylius\Component\Payment\Model\PaymentInterface;
use Stripe;

class CapturePaymentTest extends TestCase
{
    use ProphecyTrait;

    private $capturePayment;

    public function setUp(): void
    {
        $this->stripeManager = $this->prophesize(StripeManager::class);

        $this->gatewayResolver = $this->prophesize(GatewayResolver::class);

        $this->stripeGateway = new Gateway\Stripe($this->stripeManager->reveal());

        $this->gateway = new Gateway(
            $this->gatewayResolver->reveal(),
            ['stripe' => $this->stripeGateway]
        );

        $this->stateMachineFactory = $this->prophesize(StateMachineFactoryInterface::class);

        $this->capturePayment = new CapturePayment(
            $this->gateway,
            $this->stateMachineFactory->reveal(),
            new NullLogger()
        );
    }

    public function testDoesNothingWhenChargeIsAlreadyCaptured()
    {
        $payment = new Payment();
        $payment->setAmount(3350);
        $payment->setCurrencyCode('EUR');
        $payment->setPaymentMethodTypes(['giropay']);

        $order = $this->prophesize(OrderInterface::class);

        $order
            ->hasVendor()
            ->willReturn(true);
        $order
            ->isFree()
            ->willReturn(true);
        $order
            ->getPayments()
            ->willReturn(new ArrayCollection([$payment]));
        $order
            ->getNumber()
            ->willReturn('ABC123');

        $payment->setOrder($order->reveal());

        $this->stripeManager
            ->capture(Argument::type(PaymentInterface::class))
            ->shouldNotBeCalled();

        call_user_func_array($this->capturePayment, [ new OrderFulfilled($order->reveal()) ]);
    }

    public function testCapturesPaymentForFulfilledOrders()
    {
        $payment = new Payment();
        $payment->setAmount(3350);
        $payment->setCurrencyCode('EUR');
        $payment->setState(PaymentInterface::STATE_AUTHORIZED);

        $order = $this->prophesize(OrderInterface::class);

        $order
            ->hasVendor()
            ->willReturn(true);
        $order
            ->isEmpty()
            ->willReturn(false);
        $order
            ->getItemsTotal()
            ->willReturn(3000);
        $order
            ->getTotal()
            ->willReturn(3350);
        $order
            ->getPayments()
            ->willReturn(new ArrayCollection([$payment]));
        $order
            ->getNumber()
            ->willReturn('ABC123');

        $payment->setOrder($order->reveal());

        $this->stripeManager
            ->capture($payment)
            ->shouldBeCalled();

        call_user_func_array($this->capturePayment, [ new OrderFulfilled($order->reveal()) ]);
    }

    public function testFailsPaymentWhenCaptureIsRefused()
    {
        $payment = new Payment();
        $payment->setAmount(17600);
        $payment->setCurrencyCode('EUR');
        $payment->setState(PaymentInterface::STATE_AUTHORIZED);

        $order = $this->prophesize(OrderInterface::class);

        $order->hasVendor()->willReturn(true);
        $order->isEmpty()->willReturn(false);
        $order->getId()->willReturn(1);
        $order->getItemsTotal()->willReturn(17600);
        $order->getTotal()->willReturn(17600);
        $order->getPayments()->willReturn(new ArrayCollection([$payment]));
        $order->getNumber()->willReturn('ABC123');

        $payment->setOrder($order->reveal());

        // Stripe refuses to capture more than was authorized
        $this->stripeManager
            ->capture($payment)
            ->willThrow(new \Exception('amount_too_large'));

        $stateMachine = $this->prophesize(StateMachineInterface::class);
        $stateMachine
            ->can(PaymentTransitions::TRANSITION_FAIL)
            ->willReturn(true);

        // The payment must not go on to be completed by UpdateState
        $stateMachine
            ->apply(PaymentTransitions::TRANSITION_FAIL)
            ->shouldBeCalled();

        $this->stateMachineFactory
            ->get($payment, PaymentTransitions::GRAPH)
            ->willReturn($stateMachine->reveal());

        call_user_func_array($this->capturePayment, [ new OrderFulfilled($order->reveal()) ]);

        $this->assertEquals('amount_too_large', $payment->getLastError());
    }

    public function testDoesNothingForCancelledOrders()
    {
        $payment = new Payment();
        $payment->setAmount(3350);
        $payment->setCurrencyCode('EUR');
        $payment->setState(PaymentInterface::STATE_AUTHORIZED);

        $order = $this->prophesize(OrderInterface::class);

        $order
            ->hasVendor()
            ->willReturn(true);
        $order
            ->isEmpty()
            ->willReturn(false);
        $order
            ->getItemsTotal()
            ->willReturn(3000);
        $order
            ->getTotal()
            ->willReturn(3350);
        $order
            ->getPayments()
            ->willReturn(new ArrayCollection([$payment]));
        $order
            ->getNumber()
            ->willReturn('ABC123');

        $payment->setOrder($order->reveal());

        $this->stripeManager
            ->capture($payment)
            ->shouldNotBeCalled();

        call_user_func_array($this->capturePayment, [ new OrderCancelled($order->reveal()) ]);
    }

    public function testCapturesPaymentForCancelledOrdersWithNoShowReason()
    {
        $payment = new Payment();
        $payment->setAmount(3350);
        $payment->setCurrencyCode('EUR');
        $payment->setState(PaymentInterface::STATE_AUTHORIZED);

        $order = $this->prophesize(OrderInterface::class);

        $order
            ->hasVendor()
            ->willReturn(true);
        $order
            ->isEmpty()
            ->willReturn(false);
        $order
            ->getItemsTotal()
            ->willReturn(3000);
        $order
            ->getTotal()
            ->willReturn(3350);
        $order
            ->getPayments()
            ->willReturn(new ArrayCollection([$payment]));
        $order
            ->getNumber()
            ->willReturn('ABC123');

        $payment->setOrder($order->reveal());

        $this->stripeManager
            ->capture($payment)
            ->shouldBeCalled();

        call_user_func_array($this->capturePayment, [ new OrderCancelled($order->reveal(), OrderInterface::CANCEL_REASON_NO_SHOW) ]);
    }
}
