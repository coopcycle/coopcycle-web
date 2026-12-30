<?php

namespace Tests\AppBundle\Payment;

use AppBundle\Edenred\Client as EdenredClient;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Sylius\Payment;
use AppBundle\Payment\Gateway;
use AppBundle\Payment\GatewayResolver;
use AppBundle\Service\PaygreenManager;
use AppBundle\Service\StripeManager;
use Doctrine\Common\Collections\Collection;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Stripe;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethod;

class GatewayTest extends TestCase
{
    use ProphecyTrait;

    private $stripeManager;

    private $handler;

    public function setUp(): void
    {
        $this->stripeManager = $this->prophesize(StripeManager::class);
        $this->gatewayResolver = $this->prophesize(GatewayResolver::class);
        $this->edenred = $this->prophesize(EdenredClient::class);

        $this->paygreenManager = $this->prophesize(PaygreenManager::class);

        $this->stripeGateway = new Gateway\Stripe($this->stripeManager->reveal());
        $this->paygreenGateway = new Gateway\Paygreen($this->paygreenManager->reveal());
        $this->edenredGateway = new Gateway\Edenred($this->edenred->reveal());

        $this->gateway = new Gateway(
            $this->gatewayResolver->reveal(),
            [
                'stripe' => $this->stripeGateway,
                'edenred' => $this->edenredGateway,
                'paygreen' => $this->paygreenGateway,
            ]
        );
    }

    public function testAuthorizeWithPaymentIntent()
    {
        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);

        $paymentIntent = Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_12345678',
            'status' => 'requires_source_action',
            'next_action' => [
                'type' => 'use_stripe_sdk'
            ],
            'client_secret' => ''
        ]);
        $payment->setPaymentIntent($paymentIntent);

        $order = new Order();
        $order->addPayment($payment);

        $this->stripeManager
            ->confirmIntent($payment)
            ->willReturn($paymentIntent)
            ->shouldBeCalled();

        $this->gateway->authorize($payment, ['token' => 'pi_12345678']);
    }

    public function testAuthorizeWithPaymentIntentMismatch()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payment Intent mismatch');

        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);

        $paymentIntent = Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_12345678',
            'status' => 'requires_source_action',
            'next_action' => [
                'type' => 'use_stripe_sdk'
            ],
            'client_secret' => ''
        ]);
        $payment->setPaymentIntent($paymentIntent);

        $order = new Order();
        $order->addPayment($payment);

        $this->stripeManager
            ->confirmIntent($payment)
            ->shouldNotBeCalled();

        $this->gateway->authorize($payment, ['token' => 'pi_98765432']);
    }

    public function testAuthorizeWithCartRaisedAfterAuthorization()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payment Intent "pi_12345678" authorized 1600, but the order now amounts to 17600');

        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);

        $paymentIntent = Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_12345678',
            'status' => 'requires_capture',
            'amount' => 1600,
            'next_action' => null,
            'client_secret' => ''
        ]);
        $payment->setPaymentIntent($paymentIntent);

        // The cart grew after the card was authorized
        $payment->setAmount(17600);

        $order = new Order();
        $order->addPayment($payment);

        // The hold is released, nothing will ever capture this intent
        $this->stripeManager
            ->cancelIntent($payment)
            ->shouldBeCalled();

        $this->stripeManager
            ->confirmIntent($payment)
            ->shouldNotBeCalled();

        $this->gateway->authorize($payment, ['token' => 'pi_12345678']);
    }

    public function testAuthorizeWithCartLoweredAfterAuthorization()
    {
        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);

        $paymentIntent = Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_12345678',
            'status' => 'requires_capture',
            'amount' => 1600,
            'next_action' => null,
            'client_secret' => ''
        ]);
        $payment->setPaymentIntent($paymentIntent);

        // A gift card took part of the total after the intent was created:
        // capturing less than was authorized is legitimate
        $payment->setAmount(900);

        $order = new Order();
        $order->addPayment($payment);

        $this->stripeManager
            ->cancelIntent($payment)
            ->shouldNotBeCalled();

        $this->gateway->authorize($payment, ['token' => 'pi_12345678']);

        $this->assertEquals(1600, $payment->getPaymentIntentAmount());
    }

    public function testAuthorizeWithPaymentIntentPredatingAmountTracking()
    {
        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);

        // A payment created before the intent amount was recorded
        $payment->setDetails([
            'payment_intent' => 'pi_12345678',
            'payment_intent_status' => 'requires_capture',
        ]);
        $payment->setAmount(17600);

        $order = new Order();
        $order->addPayment($payment);

        $this->stripeManager
            ->cancelIntent($payment)
            ->shouldNotBeCalled();

        $this->gateway->authorize($payment, ['token' => 'pi_12345678']);

        $this->assertNull($payment->getPaymentIntentAmount());
    }

    public function testAuthorizePaygreenWithPaymentOrderOfAnotherOrder()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payment Order mismatch');

        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);
        $payment->setAmount(17600);
        $payment->setPaygreenPaymentOrderId('po_mine');

        $order = new Order();
        $order->addPayment($payment);

        $this->gatewayResolver->resolveForPayment($payment)->willReturn('paygreen');

        // The Payment Order of an earlier order is never even looked up
        $this->paygreenManager->getPaymentOrder('po_theirs')->shouldNotBeCalled();

        $this->gateway->authorize($payment, ['token' => 'po_theirs']);
    }

    public function testAuthorizePaygreenWithCartRaisedAfterAuthorization()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payment Order "po_mine" authorized 1600, but the order now amounts to 17600');

        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);
        $payment->setAmount(17600);
        $payment->setPaygreenPaymentOrderId('po_mine');

        $order = new Order();
        $order->addPayment($payment);

        $this->gatewayResolver->resolveForPayment($payment)->willReturn('paygreen');

        $this->paygreenManager->getPaymentOrder('po_mine')->willReturn([
            'id' => 'po_mine',
            'amount' => 1600,
            'status' => 'payment_order.authorized',
        ]);

        $this->paygreenManager->getPaymentsFromPaymentOrder('po_mine')->shouldNotBeCalled();

        $this->gateway->authorize($payment, ['token' => 'po_mine']);
    }

    public function testRefund()
    {
        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_COMPLETED);

        $stripeRefund = Stripe\Refund::constructFrom([
            'id' => 're_123456',
            'amount' => 500,
        ]);

        $this->stripeManager
            ->refund($payment, 500)
            ->willReturn($stripeRefund)
            ->shouldBeCalled();

        $this->assertFalse($payment->hasRefunds());

        $this->gateway->refund($payment, 500);

        $this->assertTrue($payment->hasRefunds());
        $this->assertCount(1, $payment->getRefunds());
        $this->assertInstanceOf(Collection::class, $payment->getRefunds());
    }

    public function testRefundEdenred()
    {
        $method = new PaymentMethod();
        $method->setCode('EDENRED');

        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_COMPLETED);
        $payment->setMethod($method);
        $payment->setAmount(3800);

        $this->edenred
            ->refund($payment, 1000)
            ->shouldBeCalled();

        $this->assertFalse($payment->hasRefunds());

        $this->gateway->refund($payment, 1000);

        $this->assertTrue($payment->hasRefunds());
        $this->assertCount(1, $payment->getRefunds());
        $this->assertInstanceOf(Collection::class, $payment->getRefunds());
    }

    public function testAuthorizeAndAttachPaymentMethod()
    {
        $payment = new Payment();
        $payment->setState(PaymentInterface::STATE_CART);

        $paymentIntent = Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_12345678',
            'status' => 'succeeded',
            'next_action' => null,
            'client_secret' => ''
        ]);
        $payment->setPaymentIntent($paymentIntent);
        $payment->setPaymentDataToSaveAndReuse('pm_12345678');

        $order = new Order();
        $order->addPayment($payment);

        $this->stripeManager
            ->attachPaymentMethodToCustomer($payment)
            ->shouldBeCalled();

        $this->gateway->authorize($payment, ['token' => 'pi_12345678']);
    }
}
