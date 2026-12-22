<?php

namespace Tests\AppBundle\Service;

use AppBundle\Entity\Loyalty\LoyaltyPointsEntry;
use AppBundle\Entity\Loyalty\LoyaltyReward;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Service\EmailManager;
use AppBundle\Sylius\Promotion\Action\DeliveryPercentageDiscountPromotionActionCommand;
use AppBundle\Sylius\Promotion\Action\FixedDiscountPromotionActionCommand;
use AppBundle\Sylius\Promotion\Action\PercentageDiscountPromotionActionCommand;
use AppBundle\Sylius\Promotion\PromotionCouponInterface;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Functional smoke test exercising the real Twig + MJML rendering pipeline
 * for the loyalty reward email, in the same spirit as
 * EmailManagerReferralTest: the reward description branches on the reward
 * type, and a mocked renderer would never notice a missing translation key
 * or a template that doesn't compile.
 */
class EmailManagerLoyaltyTest extends KernelTestCase
{
    use ProphecyTrait;

    private EmailManager $emailManager;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->emailManager = self::getContainer()->get(EmailManager::class);
    }

    private function createEntry(LoyaltyReward $reward, string $code = 'LOYAL123'): LoyaltyPointsEntry
    {
        $coupon = $this->prophesize(PromotionCouponInterface::class);
        $coupon->getCode()->willReturn($code);
        $coupon->getExpiresAt()->willReturn(new \DateTime('2026-04-05'));

        $customer = new Customer();
        $customer->setFirstName('Alexandre');
        $customer->setLastName('Segura');

        $entry = LoyaltyPointsEntry::debit($customer, $reward->getPointsCost());
        $entry->setReward($reward);
        $entry->setCoupon($coupon->reveal());

        return $entry;
    }

    public function testFixedAmountRewardMessageRenders(): void
    {
        $reward = new LoyaltyReward();
        $reward->setName('5 € off');
        $reward->setPointsCost(500);
        $reward->setRewardType(FixedDiscountPromotionActionCommand::TYPE);
        $reward->setRewardAmount(500);

        $message = $this->emailManager->createLoyaltyRewardRedeemedMessage($this->createEntry($reward));
        $body = $message->getHtmlBody();

        $this->assertNotEmpty($message->getSubject());
        $this->assertStringContainsString('LOYAL123', $body);
        // The app under test runs with COOPCYCLE_LOCALE=fr.
        $this->assertStringContainsString('Alexandre Segura', $body);
        $this->assertStringContainsString('500 points de fidélité', $body);
        $this->assertStringContainsString('Code promo', $body);
    }

    public function testFreeDeliveryRewardMessageRenders(): void
    {
        $reward = new LoyaltyReward();
        $reward->setName('Free delivery');
        $reward->setPointsCost(300);
        $reward->setRewardType(DeliveryPercentageDiscountPromotionActionCommand::TYPE);

        $message = $this->emailManager->createLoyaltyRewardRedeemedMessage($this->createEntry($reward));
        $body = $message->getHtmlBody();

        // Described from the reward *type*, not from the admin-typed name,
        // which is why "Free delivery" above must not be what shows up.
        $this->assertStringContainsString('Livraison gratuite', $body);
        $this->assertStringNotContainsString('Free delivery', $body);
    }

    public function testPercentageRewardMessageRenders(): void
    {
        $reward = new LoyaltyReward();
        $reward->setName('10% off');
        $reward->setPointsCost(1);
        $reward->setRewardType(PercentageDiscountPromotionActionCommand::TYPE);
        $reward->setRewardPercentage(10.0);

        $message = $this->emailManager->createLoyaltyRewardRedeemedMessage($this->createEntry($reward));
        $body = $message->getHtmlBody();

        $this->assertStringContainsString('10', $body);
        // Singular branch of the pluralised body.
        $this->assertStringContainsString('1 point de fidélité', $body);
    }

    /**
     * getFullName() is an empty string, not null, for a customer who never
     * filled their name in -- which would otherwise render "Bonjour ,".
     */
    public function testMessageRendersWithoutACustomerName(): void
    {
        $reward = new LoyaltyReward();
        $reward->setName('Free delivery');
        $reward->setPointsCost(300);
        $reward->setRewardType(DeliveryPercentageDiscountPromotionActionCommand::TYPE);

        $coupon = $this->prophesize(PromotionCouponInterface::class);
        $coupon->getCode()->willReturn('NONAME01');
        $coupon->getExpiresAt()->willReturn(new \DateTime('2026-04-05'));

        $entry = LoyaltyPointsEntry::debit(new Customer(), 300);
        $entry->setReward($reward);
        $entry->setCoupon($coupon->reveal());

        $body = $this->emailManager->createLoyaltyRewardRedeemedMessage($entry)->getHtmlBody();

        $this->assertStringContainsString('NONAME01', $body);
        $this->assertStringNotContainsString('Bonjour ,', $body);
    }
}
