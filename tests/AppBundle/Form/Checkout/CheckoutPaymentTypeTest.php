<?php

namespace Tests\AppBundle\Form\Checkout;

use AppBundle\Edenred\Authentication as EdenredAuthentication;
use AppBundle\Edenred\Client as EdenredPayment;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Form\Checkout\CheckoutPayment;
use AppBundle\Form\Checkout\CheckoutPaymentType;
use AppBundle\Payment\GatewayResolver;
use AppBundle\Service\GiftCard\GiftCardManager;
use AppBundle\Service\PaygreenManager;
use AppBundle\Service\SettingsManager;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\TypeTestCase;

/**
 * A gift card and a meal voucher cannot be combined: GiftCardManager refuses
 * the pair, and it refuses it by dropping the gift card, so a customer who
 * picks Edenred on an order a gift card had already paid for is quietly
 * charged the full price a second time. The only safe fix is to not offer
 * the choice, which is what this form has to do.
 */
class CheckoutPaymentTypeTest extends TypeTestCase
{
    private MockObject $giftCardManager;
    private MockObject $paygreenManager;
    private MockObject $edenredPayment;

    protected function getExtensions(): array
    {
        $settingsManager = $this->createMock(SettingsManager::class);
        $settingsManager->method('supportsCardPayments')->willReturn(true);

        $gatewayResolver = $this->createMock(GatewayResolver::class);
        $gatewayResolver->method('resolveForOrder')->willReturn('stripe');

        $edenredAuthentication = $this->createMock(EdenredAuthentication::class);
        $edenredAuthentication->method('getAuthorizeUrl')->willReturn('https://edenred.example.org/authorize');

        $this->edenredPayment = $this->createMock(EdenredPayment::class);
        $this->edenredPayment->method('hasValidCredentials')->willReturn(true);
        $this->edenredPayment->method('getMaxAmount')->willReturn(1000);

        $this->paygreenManager = $this->createMock(PaygreenManager::class);
        $this->paygreenManager->method('getEnabledPlatforms')
            ->willReturn(['restoflash', 'conecs', 'swile', 'apple_pay']);

        $this->giftCardManager = $this->createMock(GiftCardManager::class);

        $type = new CheckoutPaymentType(
            $gatewayResolver,
            $edenredAuthentication,
            $this->edenredPayment,
            $settingsManager,
            $this->paygreenManager,
            $this->giftCardManager,
            false
        );

        return [
            new \Symfony\Component\Form\PreloadedExtension([$type], []),
        ];
    }

    private function buildForm(bool $hasGiftCard, int $total = 2450, int $giftCardTotal = 0): FormInterface
    {
        $restaurant = $this->createMock(LocalBusiness::class);
        $restaurant->method('getPaygreenShopId')->willReturn('shop_123');

        // The concrete class: supportsEdenred()/supportsPaygreen() are not on
        // OrderInterface.
        $order = $this->createMock(Order::class);
        $order->method('getTotal')->willReturn($total);
        $order->method('getGiftCardTotal')->willReturn($giftCardTotal);
        $order->method('supportsEdenred')->willReturn(true);
        $order->method('supportsPaygreen')->willReturn(true);
        $order->method('supportsCashOnDelivery')->willReturn(false);
        $order->method('getRestaurant')->willReturn($restaurant);
        $order->method('getCustomer')->willReturn(new Customer());

        $this->giftCardManager->method('isApplied')->willReturn($hasGiftCard);

        return $this->factory->create(CheckoutPaymentType::class, new CheckoutPayment($order));
    }

    private function choices(FormInterface $form): array
    {
        return array_map(
            fn ($view) => $view->value,
            $form->get('method')->createView()->vars['choices']
        );
    }

    public function testWithoutAGiftCardEveryMethodIsOffered(): void
    {
        $choices = $this->choices($this->buildForm(hasGiftCard: false));

        $this->assertContains('card', $choices);
        $this->assertContains('edenred', $choices);
        $this->assertContains('restoflash', $choices);
        $this->assertContains('conecs', $choices);
        $this->assertContains('swile', $choices);
    }

    public function testAGiftCardTakesEveryMealVoucherOffTheList(): void
    {
        $choices = $this->choices($this->buildForm(hasGiftCard: true, giftCardTotal: 1000));

        $this->assertContains('card', $choices);
        $this->assertNotContains('edenred', $choices);
        $this->assertNotContains('restoflash', $choices);
        $this->assertNotContains('conecs', $choices);
        $this->assertNotContains('swile', $choices);
    }

    /**
     * Nothing is charged whichever method is picked, so a picker would only
     * invite a meaningless choice -- and with Paygreen, a hosted payment
     * page for an amount of zero.
     */
    public function testACardCoveringEverythingLeavesASingleChoice(): void
    {
        $form = $this->buildForm(hasGiftCard: true, total: 2450, giftCardTotal: 2450);

        $this->assertSame(['card'], $this->choices($form));
        $this->assertSame('card', $form->get('method')->getData());
    }
}
