<?php

namespace AppBundle\Sylius\Order;

use AppBundle\DataType\TsRange;
use AppBundle\Entity\Address;
use AppBundle\Entity\BusinessAccount;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\GiftCard\GiftCard;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\Hub;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\OrderEvent;
use AppBundle\Entity\Sylius\PriceInterface;
use AppBundle\Entity\Vendor;
use AppBundle\LoopEat\LoopeatAwareInterface;
use AppBundle\LoopEat\OAuthCredentialsInterface as LoopeatOAuthCredentialsInterface;
use AppBundle\Pricing\ManualSupplements;
use Doctrine\Common\Collections\Collection;
use Sylius\Component\Channel\Model\ChannelAwareInterface;
use Sylius\Component\Customer\Model\CustomerAwareInterface;
use Sylius\Component\Order\Model\OrderInterface as BaseOrderInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentsSubjectInterface;
use Sylius\Component\Promotion\Model\PromotionCouponAwarePromotionSubjectInterface;
use Sylius\Component\Promotion\Model\PromotionSubjectInterface;
use Symfony\Component\Security\Core\User\UserInterface;

interface OrderInterface extends
    BaseOrderInterface,
    PaymentsSubjectInterface,
    ChannelAwareInterface,
    PromotionSubjectInterface,
    PromotionCouponAwarePromotionSubjectInterface,
    CustomerAwareInterface,
    OrderSupportInterface,
    LoopeatAwareInterface,
    LoopeatOAuthCredentialsInterface
{
    public const STATE_ACCEPTED = 'accepted';
    public const STATE_REFUSED = 'refused';

    /**
     * @var string
     * The order was cancelled because customer contacted us to cancel.
     */
    public const CANCEL_REASON_CUSTOMER = 'CUSTOMER';

    /**
     * @var string
     * The order was cancelled because the establishment is sold out.
     */
    public const CANCEL_REASON_SOLD_OUT = 'SOLD_OUT';

    /**
     * @var string
     * The order was cancelled because the establishment is in "rush" mode and can't cope.
     */
    public const CANCEL_REASON_RUSH_HOUR = 'RUSH_HOUR';

    /**
     * @var string
     * The order was cancelled because the customer didn't show up.
     */
    public const CANCEL_REASON_NO_SHOW = 'NO_SHOW';

    public function getItemsSorted(): Collection;

    public function getTaxTotal(): int;

    public function getItemsTaxTotal(): int;

    public function getIncidentTaxTotal(): int;

    public function getTaxTotalByRate($taxRate): int;

    public function getItemsTaxTotalByRate($taxRate): int;

    public function getFeeTotal(): int;

    public function getRevenue(): int;

    /**
     * What Stripe charged in processing fees on this order, recorded as a
     * neutral adjustment when the charge is captured.
     */
    public function getStripeFeeTotal(): int;

    public function getRestaurant(): ?LocalBusiness;

    public function getShippingAddress(): ?Address;

    public function getBillingAddress(): ?Address;

    public function getShippedAt(): ?\DateTime;

    public function getPickupExpectedAt();

    public function getShippingTimeRange(): ?TsRange;


    public function getLastPayment(?string $state = null): ?PaymentInterface;

    public function getDelivery(): ?Delivery;

    public function setDelivery(Delivery $delivery): void;

    /**
     * @return Collection|OrderEvent[]
     */
    public function getEvents(): Collection;

    public function containsDisabledProduct(): bool;

    public function isTakeaway(): bool;

    public function getFulfillmentMethod(): string;

    public function getItemsTotalExcludingTax(): int;

    /**
     * Weight of the items in grams
     */
    public function getItemsWeight(): ?int;

    /*
     * @return UserInterface|null
     */
    public function getUser(): ?UserInterface;

    /**
     * As we've introduced the concept of Business Account for Orders associated with one of it
     * all the vendor information should be consumed from the Restaurant entity.
     *
     * Use this method to get vendor data like ID, name, address, etc.
     */
    public function getVendor(): ?Vendor;

    /**
     * As we've introduced the concept of Business Account for Orders associated with one of it
     * all the setup information should be consumed from the BusinessRestaurantGroup entity.
     * For Orders without association with a Business Account the setup information should be consumed
     * as usual (from the Restaurant).
     *
     * Use this method to get vendor setup like contract, fulfillmentMethods, closingRules,
     * shippingOptionsDays, openingHours.
     */
    public function getVendorConditions(): ?Vendor;

    public function hasVendor(): bool;

    public function getVendors(): Collection;

    public function getTransferAmount(LocalBusiness $subVendor): int;

    public function getItemsGroupedByVendor(): \SplObjectStorage;

    public function getPercentageForRestaurant(LocalBusiness $restaurant): float;

    public function addRestaurant(LocalBusiness $restaurant, int $itemsTotal, int $transferAmount);

    public function getRestaurants(): Collection;

    public function isMultiVendor(): bool;

    public function getPickupAddress(): ?Address;

    public function getAlcoholicItemsTotal(): int;

    public function isLoopeat(): bool;

    public function getTipAmount();

    public function isFree(): bool;

    public function isReusablePackagingEnabled();

    public function getPaymentMethod(): ?string;

    public function hasEvent(string $type): bool;

    public function getBusinessAccount(): ?BusinessAccount;

    public function setBusinessAccount(BusinessAccount $businessAccount): void;

    public function isBusiness(): bool;

    public function getPickupAddresses(): Collection;

    /**
     * To get bookmarks that current user has access to use OrderManager::hasBookmark instead
     * @return Collection all bookmarks set by different users
     */
    public function getBookmarks(): Collection;


    public function getLastPaymentByMethod(string|array $method, ?string $state = null): ?PaymentInterface;

    /**
     * The gift card applied to this cart, if any. Attaching one does not
     * change the order total -- a gift card is a means of payment, not a
     * discount.
     */
    public function getGiftCard(): ?GiftCard;

    public function setGiftCard(?GiftCard $giftCard): void;

    public function getGiftCardPayment(): ?PaymentInterface;

    /**
     * Whether this order settles the gift-card way: charged on the platform
     * account, then transferred to the restaurant.
     */
    public function hasGiftCardPayment(): bool;

    public function getGiftCardTotal(): int;

    public function isFoodtech(): bool;

    public function getDeliveryPrice(): PriceInterface;

    /**
     * The rule set a dispatcher chose to price this order with, if any
     */
    public function getPricingRuleSet(): ?PricingRuleSet;

    public function setPricingRuleSet(?PricingRuleSet $pricingRuleSet): void;

    public function getManualSupplements(): ManualSupplements;

    public function getExports(): Collection;

    public function isEnBoiteLePlat(): bool;

    public function isEnBoiteLePlatPlatformFee(): bool;

    public function getNotificationRecipients(): array;
}
