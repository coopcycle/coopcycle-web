<?php

namespace AppBundle\Entity;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use AppBundle\Action\MyRestaurants;
use AppBundle\Action\Restaurant\Close as CloseController;
use AppBundle\Action\Restaurant\Menu;
use AppBundle\Action\Restaurant\Deliveries as RestaurantDeliveriesController;
use AppBundle\Action\Restaurant\ReusablePackagings;
use AppBundle\Action\Restaurant\Menus;
use AppBundle\Action\Restaurant\Orders;
use AppBundle\Api\Dto\MenuInput;
use AppBundle\Api\Dto\RestaurantInput;
use AppBundle\Api\State\UpdateRestaurantProcessor;
use AppBundle\Api\State\RestaurantProvider;
use AppBundle\Api\State\RestaurantMenuProcessor;
use AppBundle\Api\State\RestaurantTimingProvider;
use AppBundle\Entity\Base\LocalBusiness as BaseLocalBusiness;
use AppBundle\Entity\Address;
use AppBundle\Entity\LocalBusiness\CatalogInterface;
use AppBundle\Entity\LocalBusiness\CatalogTrait;
use AppBundle\Entity\LocalBusiness\ClosingRulesTrait;
use AppBundle\Entity\LocalBusiness\DayOfWeekAddress;
use AppBundle\Entity\LocalBusiness\DayOfWeekDeliveryPerimeterExpression;
use AppBundle\Entity\LocalBusiness\DeliveryPerimeterExpressionResolver;
use AppBundle\Entity\LocalBusiness\FoodEstablishmentTrait;
use AppBundle\Entity\LocalBusiness\FulfillmentMethod;
use AppBundle\Entity\LocalBusiness\FulfillmentMethodsTrait;
use AppBundle\Entity\LocalBusiness\ImageTrait;
use AppBundle\Entity\LocalBusiness\ShippingOptionsInterface;
use AppBundle\Entity\LocalBusiness\ShippingOptionsTrait;
use AppBundle\Entity\Model\CustomFailureReasonInterface;
use AppBundle\Entity\Model\CustomFailureReasonTrait;
use AppBundle\Entity\Model\OrganizationAwareInterface;
use AppBundle\Entity\Model\OrganizationAwareTrait;
use AppBundle\Entity\Model\TaggableInterface;
use AppBundle\Entity\Model\TaggableTrait;
use AppBundle\Enum\FoodEstablishment;
use AppBundle\Enum\Store;
use AppBundle\LoopEat\OAuthCredentialsTrait as LoopEatOAuthCredentialsTrait;
use AppBundle\OpeningHours\OpenCloseInterface;
use AppBundle\OpeningHours\OpenCloseTrait;
use AppBundle\Sylius\Product\ProductInterface;
use AppBundle\Validator\Constraints\IsActivableRestaurant as AssertIsActivableRestaurant;
use Carbon\Carbon;
use Cocur\Slugify\Slugify;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Gedmo\SoftDeleteable\Traits\SoftDeleteable;
use Gedmo\SoftDeleteable\SoftDeleteable as SoftDeleteableInterface;
use Sylius\Component\Promotion\Model\PromotionInterface;
use Sylius\Component\Promotion\Model\PromotionCouponInterface;
use Gedmo\Timestampable\Traits\Timestampable;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Annotation\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Annotation as Vich;

#[Vich\Uploadable]
#[ApiResource(
    shortName: 'Restaurant',
    operations: [
        new Get(
            normalizationContext: [
                'groups' => [
                    'restaurant',
                    'address',
                    'order',
                    'restaurant_potential_action'
                ]
            ],
            security: 'is_granted(\'view\', object)'
        ),
        new Delete(security: 'is_granted(\'ROLE_ADMIN\')'),
        new Get(
            uriTemplate: '/restaurants/{id}/menu',
            controller: Menu::class,
            normalizationContext: ['groups' => ['restaurant_menu']]
        ),
        new Get(
            uriTemplate: '/restaurants/{id}/menus',
            controller: Menus::class,
            normalizationContext: ['groups' => ['restaurant_menus']]
        ),
        new Put(
            denormalizationContext: ['groups' => ['restaurant_update']],
            security: 'is_granted(\'edit\', object)',
            input: RestaurantInput::class,
            processor: UpdateRestaurantProcessor::class
        ),
        new Put(
            uriTemplate: '/restaurants/{id}/close',
            controller: CloseController::class,
            security: 'is_granted(\'edit\', object)'
        ),
        new Get(
            uriTemplate: '/restaurants/{id}/deliveries',
            controller: RestaurantDeliveriesController::class,
            normalizationContext: ['groups' => ['delivery', 'address', 'restaurant_delivery']],
            security: 'is_granted(\'ROLE_ADMIN\')'
        ),
        new Get(
            uriTemplate: '/restaurants/{id}/timing',
            provider: RestaurantTimingProvider::class,
            normalizationContext: ['groups' => ['restaurant_timing']]
        ),
        new Get(
            uriTemplate: '/restaurants/{id}/orders',
            controller: Orders::class,
            security: 'is_granted(\'edit\', object)'
        ),
        // ?coordinate=lat,lng narrows to the shops that deliver there;
        // ?category=, ?cuisine[]=, ?type= and ?collection= narrow the same way
        // the /shops page does (see ShopFilterExtension).
        new GetCollection(
            uriTemplate: '/restaurants',
            normalizationContext: [
                'groups' => [
                    'restaurant',
                    'address',
                    'order',
                    'restaurant_list'
                ]
            ],
            provider: RestaurantProvider::class
        ),
        new GetCollection(
            uriTemplate: '/me/restaurants',
            controller: MyRestaurants::class
        ),
        new Post(
            uriTemplate: '/restaurants/{id}/menus',
            processor: RestaurantMenuProcessor::class,
            input: MenuInput::class,
            normalizationContext: ['groups' => ['restaurant_menus']],
            denormalizationContext: ['groups' => ['restaurant_menus']],
            security: 'is_granted(\'edit\', object)'
        ),
    ],
    normalizationContext: ['groups' => ['restaurant', 'address', 'order']],
    denormalizationContext: ['groups' => ['order_create', 'restaurant_update']]
)]
#[AssertIsActivableRestaurant(groups: ['activable'])]
class LocalBusiness extends BaseLocalBusiness implements
    CatalogInterface,
    OpenCloseInterface,
    OrganizationAwareInterface,
    ShippingOptionsInterface,
    CustomFailureReasonInterface,
    TaggableInterface,
    Vendor,
    SoftDeleteableInterface
{
    use Timestampable;
    use SoftDeleteable;
    use LoopEatOAuthCredentialsTrait;
    use CatalogTrait;
    use FoodEstablishmentTrait;
    use ImageTrait;
    use OpenCloseTrait;
    use OrganizationAwareTrait;
    use ClosingRulesTrait;
    use FulfillmentMethodsTrait;
    use ShippingOptionsTrait;
    use CustomFailureReasonTrait;
    use TaggableTrait;

    /**
     * @var int
     */
    #[Groups(['restaurant'])]
    protected $id;

    protected $type = FoodEstablishment::RESTAURANT;

    /**
     * What Zelty transactions were recorded under before the method became configurable.
     */
    const DEFAULT_ZELTY_TRANSACTION_METHOD = 'CB';

    const STATE_NORMAL = 'normal';
    const STATE_RUSH = 'rush';
    const STATE_PLEDGE = 'pledge';

    /**
     * @var string The name of the item
     */
    #[ApiProperty(iris: ['http://schema.org/name'])]
    #[Assert\Type(type: 'string')]
    #[Groups(['restaurant', 'order', 'restaurant_seo', 'restaurant_simple', 'order', 'foodtech_order_minimal'])]
    protected $name;

    #[Groups(['restaurant'])]
    protected $description;

    /**
     * @var boolean Is the restaurant enabled?
     *
     * A disable restaurant is not shown to visitors, but remain accessible in preview to admins and owners.
     */
    #[Groups(['restaurant'])]
    protected $enabled = false;

    protected $quotesAllowed = false;

    /**
     * @var bool
     */
    #[Groups(['restaurant'])]
    protected $depositRefundEnabled = false;

    /**
     * @var bool
     */
    #[Groups(['restaurant'])]
    protected $depositRefundOptin = true;

    /**
     * @var bool
     */
    #[Groups(['order'])]
    protected $loopeatEnabled = false;

    /**
     * @var bool
     */
    #[Groups(['order'])]
    protected $loopeatMandatory = false;

    protected $pledge;

    /**
     * @var Address
     */
    #[Groups(['restaurant', 'order', 'restaurant_seo', 'restaurant_simple', 'order', 'foodtech_order_minimal'])]
    protected $address;

    /**
     * @var Address|null
     */
    protected $businessAddress;

    /**
     * @var string The website of the restaurant.
     */
    #[ApiProperty(iris: ['https://schema.org/URL'])]
    protected $website;

    protected $stripeAccounts;

    protected $owners;

    protected $exclusive = false;

    #[Groups(['restaurant', 'restaurant_update'])]
    protected $state = self::STATE_NORMAL;

    /**
     * @var Contract|null
     */
    #[Groups(['order_create'])]
    #[Assert\Valid(groups: ['Default', 'activable'])]
    protected $contract;

    /**
     * The roles needed to be able to manage Stripe Connect.
     */
    protected array $stripeConnectRoles = ['ROLE_ADMIN'];

    /**
     * The roles needed to be able to manage Mercadopago connect.
     */
    protected array $mercadopagoConnectRoles = ['ROLE_ADMIN'];

    protected $preparationTimeRules;

    protected $reusablePackagings;

    protected $promotions;

    protected $featured = false;

    protected array $stripePaymentMethods = [];

    protected $mercadopagoAccount;

    #[Groups(['restaurant'])]
    protected $edenredMerchantId;

    #[Groups(['restaurant'])]
    protected $edenredTRCardEnabled = false;

    #[Groups(['restaurant'])]
    protected $edenredEnabled = false;

    #[Groups(['restaurant'])]
    protected $edenredSyncSent = false;

    #[Groups(['restaurant'])]
    protected $hub;

    protected $vytalEnabled = false;

    protected $enBoitLePlatEnabled = false;

    protected $enBoitLePlatPlatformFee = false;

    protected $cashOnDeliveryEnabled = false;

    protected ?int $rateLimitRangeDuration;

    protected ?int $rateLimitAmount;

    protected ?string $paygreenShopId = null;

    protected string $billingMethod = 'unit';

    #[Groups(['restaurant'])]
    protected bool $autoAcceptOrdersEnabled = false;

    protected string $paymentGateway = 'stripe';

    protected bool $pawapayEnabled = true;

    protected ?string $zeltyApiKey = null;

    /**
     * Which Zelty restaurant this shop is, as Zelty numbers them.
     *
     * Zelty broadcasts its webhooks brand-wide: a dish event fired at one
     * location of a chain reaches every shop of that brand. This is what lets
     * an incoming event be matched to the shop it is actually about. Filled in
     * by ZeltyConnectService when the API key is saved, and by
     * coopcycle:zelty:backfill-restaurant-ids for shops connected before it
     * existed.
     */
    protected ?int $zeltyRestaurantId = null;

    protected ?int $zeltyDeliveryFeeDishId = null;

    /**
     * Name of the Zelty transaction method the payment is recorded under.
     * Null means the default, DEFAULT_ZELTY_TRANSACTION_METHOD.
     */
    protected ?string $zeltyTransactionMethod = null;

    /**
     * Kill switch to stop sending orders to Zelty, without losing the API key setup.
     *
     * Off until an admin turns it on: enabling goes through a check that the
     * restaurant has a delivery fee dish Zelty recognises, and a restaurant
     * that starts pushing the moment an API key is saved never passes through
     * it. Restaurants that predate this default keep whatever they have.
     */
    protected bool $zeltyOrdersEnabled = false;

    protected $dayOfWeekAddresses;

    protected $dayOfWeekDeliveryPerimeterExpressions;

    public function __construct()
    {
        $this->servesCuisine = new ArrayCollection();
        $this->closingRules = new ArrayCollection();
        $this->owners = new ArrayCollection();
        $this->products = new ArrayCollection();
        $this->productOptions = new ArrayCollection();
        $this->taxons = new ArrayCollection();
        $this->stripeAccounts = new ArrayCollection();
        $this->preparationTimeRules = new ArrayCollection();
        $this->reusablePackagings = new ArrayCollection();
        $this->promotions = new ArrayCollection();
        $this->dayOfWeekAddresses = new ArrayCollection();
        $this->dayOfWeekDeliveryPerimeterExpressions = new ArrayCollection();

        $this->fulfillmentMethods = new ArrayCollection();
        $this->addFulfillmentMethod('delivery', true);
        $this->addFulfillmentMethod('collection', false);
    }

    /**
     * Gets id.
     *
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Sets name.
     *
     * @param string $name
     *
     * @return $this
     */
    public function setName($name)
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Gets name.
     *
     * @return string
     */
    public function getName()
    {
        return $this->name;
    }

    public function getDescription()
    {
        return $this->description;
    }

    public function setDescription($description)
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled)
    {
        $this->enabled = $enabled;
    }

    public function getWebsite()
    {
        return $this->website;
    }

    public function setWebsite($website)
    {
        $this->website = $website;

        return $this;
    }

    public function getAddress()
    {
        return $this->address;
    }

    public function getBusinessAddress($fallback = false)
    {
        if ($fallback) {
            return $this->businessAddress ?? $this->address;
        }

        return $this->businessAddress;
    }

    public function setBusinessAddress(?Address $address)
    {
        $this->businessAddress = $address;
    }

    public function hasDifferentBusinessAddress()
    {
        return $this->businessAddress !== null;
    }

    public function setAddress(Address $address)
    {
        $this->address = $address;

        return $this;
    }

    public function getStripeAccounts()
    {
        return $this->stripeAccounts;
    }

    public function addStripeAccount(StripeAccount $stripeAccount)
    {
        $restaurantStripeAccount = new RestaurantStripeAccount();
        $restaurantStripeAccount->setRestaurant($this);
        $restaurantStripeAccount->setStripeAccount($stripeAccount);
        $restaurantStripeAccount->setLivemode($stripeAccount->getLivemode());

        $this->stripeAccounts->add($restaurantStripeAccount);
    }

    public function getStripeAccount($livemode)
    {
        foreach ($this->getStripeAccounts() as $stripeAccount) {
            if ($stripeAccount->isLivemode() === $livemode) {
                return $stripeAccount->getStripeAccount();
            }
        }
    }

    /**
     * @return Contract
     */
    public function getContract()
    {
        return $this->contract;
    }

    public function setContract(Contract $contract)
    {
        $this->contract = $contract;
    }

    public function getOwners(): Collection
    {
        return $this->owners;
    }

    public function getState()
    {
        return $this->state;
    }

    public function setState($state)
    {
        $this->state = $state;

        return $this;
    }

    public function getMercadopagoConnectRoles()
    {
        return $this->mercadopagoConnectRoles;
    }

    public function setMercadopagoConnectRoles($mercadopagoConnectRoles)
    {
        $this->mercadopagoConnectRoles = $mercadopagoConnectRoles;

        return $this;
    }

    public function getStripeConnectRoles()
    {
        return $this->stripeConnectRoles;
    }

    public function setStripeConnectRoles($stripeConnectRoles)
    {
        $this->stripeConnectRoles = $stripeConnectRoles;

        return $this;
    }

    public function getPreparationTimeRules()
    {
        return $this->preparationTimeRules;
    }

    public function setPreparationTimeRules($preparationTimeRules)
    {
        $this->preparationTimeRules->clear();

        foreach ($preparationTimeRules as $preparationTimeRule) {
            $this->addPreparationTimeRule($preparationTimeRule);
        }

        return $this;
    }

    public function addPreparationTimeRule($preparationTimeRule)
    {
        $preparationTimeRule->setRestaurant($this);

        $this->preparationTimeRules->add($preparationTimeRule);

        return $this;
    }

    /**
     * @return mixed
     */
    public function getPledge()
    {
        return $this->pledge;
    }

    /**
     * @param mixed $pledge
     *
     * @return self
     */
    public function setPledge($pledge)
    {
        $this->pledge = $pledge;

        return $this;
    }

    public function isExclusive(): bool
    {
        return $this->exclusive;
    }

    public function setExclusive(bool $exclusive)
    {
        $this->exclusive = $exclusive;

        return $this;
    }

    /**
     * @return mixed
     */
    public function isDepositRefundEnabled()
    {
        return $this->depositRefundEnabled;
    }

    /**
     * @param mixed $depositRefundEnabled
     *
     * @return self
     */
    public function setDepositRefundEnabled($depositRefundEnabled)
    {
        $this->depositRefundEnabled = $depositRefundEnabled;

        return $this;
    }

    public function isDepositRefundOptin(): bool
    {
        if ($this->isLoopeatEnabled()) {

            return true;
        }

        return $this->depositRefundOptin;
    }

    /**
     * @return self
     */
    public function setDepositRefundOptin(bool $depositRefundOptin)
    {
        $this->depositRefundOptin = $depositRefundOptin;

        return $this;
    }

    /**
     * @return mixed
     */
    public function isQuotesAllowed()
    {
        return $this->quotesAllowed;
    }

    /**
     * @param mixed $quotesAllowed
     *
     * @return self
     */
    public function setQuotesAllowed($quotesAllowed)
    {
        $this->quotesAllowed = $quotesAllowed;

        return $this;
    }

    public function getReusablePackagings()
    {
        return $this->reusablePackagings;
    }

    /**
     * @param mixed $reusablePackagings
     *
     * @return self
     */
    public function setReusablePackagings($reusablePackagings)
    {
        $this->reusablePackagings = $reusablePackagings;

        return $this;
    }

    /**
     * @return self
     */
    public function addReusablePackaging(ReusablePackaging $reusablePackaging)
    {
        $reusablePackaging->setRestaurant($this);

        $this->reusablePackagings->add($reusablePackaging);

        return $this;
    }

    /**
     * @return bool
     */
    public function hasReusablePackaging(ReusablePackaging $reusablePackaging)
    {
        return $this->reusablePackagings->contains($reusablePackaging);
    }

    /**
     * @return bool
     */
    public function hasReusablePackagingWithName(string $name)
    {
        foreach ($this->reusablePackagings as $reusablePackaging) {
            if ($reusablePackaging->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool
     */
    public function isLoopeatEnabled()
    {
        return $this->loopeatEnabled;
    }

    /**
     * @param bool $loopeatEnabled
     *
     * @return self
     */
    public function setLoopeatEnabled($loopeatEnabled)
    {
        $this->loopeatEnabled = $loopeatEnabled;

        return $this;
    }

    public function isLoopeatMandatory(): bool
    {
        return $this->loopeatMandatory;
    }

    public function setLoopeatMandatory(bool $loopeatMandatory): self
    {
        $this->loopeatMandatory = $loopeatMandatory;

        return $this;
    }

    public function getType()
    {
        return $this->type;
    }

    public function setType($type)
    {
        $this->type = $type;
    }

    public function getContext()
    {
        if ($found = Store::search($this->type)) {
            return Store::class;
        }

        return FoodEstablishment::class;
    }

    public function addPromotion($promotion)
    {
        if (!$this->promotions->contains($promotion)) {
            $this->promotions->add($promotion);
        }
    }

    public function getPromotions()
    {
        return $this->promotions;
    }

    public function hasPromotion($promotion)
    {
        return $this->promotions->contains($promotion);
    }

    public function isFeatured(): bool
    {
        return $this->featured;
    }

    public function setFeatured(bool $featured)
    {
        $this->featured = $featured;
    }

    /**
     * @param string $paymentMethod
     */
    public function enableStripePaymentMethod($paymentMethod)
    {
        $paymentMethods = $this->stripePaymentMethods;

        $paymentMethods[] = $paymentMethod;

        $this->stripePaymentMethods = array_unique($paymentMethods);
    }

    /**
     * @param string $paymentMethod
     */
    public function disableStripePaymentMethod($paymentMethod)
    {
        $this->stripePaymentMethods = array_filter($this->stripePaymentMethods, function ($method) use ($paymentMethod) {
            return $method !== $paymentMethod;
        });
    }

    /**
     * @param string $paymentMethod
     */
    public function isStripePaymentMethodEnabled($paymentMethod)
    {
        return in_array($paymentMethod, $this->stripePaymentMethods);
    }

    /**
     * @deprecated
     */
    public function isTakeawayEnabled(): bool
    {
        return $this->isFulfillmentMethodEnabled('collection');
    }

    /**
     * @deprecated
     */
    public function setTakeawayEnabled(bool $takeawayEnabled)
    {
        $this->addFulfillmentMethod('collection', $takeawayEnabled);
    }

    public function setMinimumAmount($method, $amount)
    {
        $fulfillmentMethod = $this->getFulfillmentMethod($method);
        if ($fulfillmentMethod) {
            $fulfillmentMethod->setMinimumAmount($amount);
        }
    }

    public function addOwner(User $owner)
    {
        $owner->addRestaurant($this);

        $this->owners->add($owner);
    }

    public function getMercadopagoAccount(): ?MercadopagoAccount
    {
        return $this->mercadopagoAccount;
    }

    public function setMercadopagoAccount(?MercadopagoAccount $account)
    {
        $this->mercadopagoAccount = $account;
    }

    public function asOriginCode(): string
    {
        return (string) $this->getId();
    }

    public function getEdenredMerchantId()
    {
        return $this->edenredMerchantId;
    }

    public function setEdenredMerchantId($edenredMerchantId)
    {
        $this->edenredMerchantId = $edenredMerchantId;
    }

    public function isEdenredEnabled()
    {
        return $this->edenredEnabled;
    }

    public function setEdenredEnabled($edenredEnabled)
    {
        $this->edenredEnabled = $edenredEnabled;
    }

    public function isEdenredTRCardEnabled()
    {
        return $this->edenredTRCardEnabled;
    }

    public function setEdenredTRCardEnabled($edenredTRCardEnabled)
    {
        $this->edenredTRCardEnabled = $edenredTRCardEnabled;
    }

    public function getEdenredSyncSent()
    {
        return $this->edenredSyncSent;
    }

    public function setEdenredSyncSent($edenredSyncSent)
    {
        $this->edenredSyncSent = $edenredSyncSent;
    }

    public function supportsEdenred(): bool
    {
        return $this->edenredEnabled && null !== $this->getEdenredMerchantId();
    }

    public function getHub(): ?Hub
    {
        return $this->hub;
    }

    public function setHub(?Hub $hub)
    {
        $this->hub = $hub;
    }

    public function belongsToHub(): bool
    {
        return null !== $this->hub;
    }

    /**
     * @return bool
     */
    public function isVytalEnabled()
    {
        return $this->vytalEnabled;
    }

    /**
     * @param bool $enabled
     *
     * @return self
     */
    public function setVytalEnabled($enabled)
    {
        $this->vytalEnabled = $enabled;

        return $this;
    }

    public static function getKeyForType($type)
    {
        $slugify = new Slugify();

        if (Store::isValid($type)) {
            foreach (Store::values() as $value) {
                if ($value->getValue() === $type) {

                    return $slugify->slugify($value->getKey());
                }
            }
        }

        foreach (FoodEstablishment::values() as $value) {
            if ($value->getValue() === $type) {

                return $slugify->slugify($value->getKey());
            }
        }
    }

    public static function getTransKeyForType($type)
    {
        if (Store::isValid($type)) {
            foreach (Store::values() as $value) {
                if ($value->getValue() === $type) {

                    return sprintf('store.%s', $value->getKey());
                }
            }
        }

        foreach (FoodEstablishment::values() as $value) {
            if ($value->getValue() === $type) {

                return sprintf('food_establishment.%s', $value->getKey());
            }
        }
    }

    public static function getTypeForKey($key)
    {
        $slugify = new Slugify();

        foreach (Store::values() as $value) {
            $typesByKey[$slugify->slugify($value->getKey())] = $value->getValue();
        }

        foreach (FoodEstablishment::values() as $value) {
            $typesByKey[$slugify->slugify($value->getKey())] = $value->getValue();
        }

        return $typesByKey[$key] ?? null;
    }

    /**
     * @return bool
     */
    public function isCashOnDeliveryEnabled()
    {
        return $this->cashOnDeliveryEnabled;
    }

    /**
     * @param bool $enabled
     *
     * @return self
     */
    public function setCashOnDeliveryEnabled($enabled)
    {
        $this->cashOnDeliveryEnabled = $enabled;

        return $this;
    }

    /**
     * @return bool
     */
    public function isEnBoitLePlatEnabled()
    {
        return $this->enBoitLePlatEnabled;
    }

    /**
     * @param bool $enabled
     *
     * @return self
     */
    public function setEnBoitLePlatEnabled($enabled)
    {
        $this->enBoitLePlatEnabled = $enabled;

        return $this;
    }

    /**
     * @return bool
     */
    public function isEnBoitLePlatPlatformFee()
    {
        return $this->enBoitLePlatPlatformFee;
    }

    /**
     * @param bool $platformFee
     *
     * @return self
     */
    public function setEnBoitLePlatPlatformFee(bool $platformFee)
    {
        $this->enBoitLePlatPlatformFee = $platformFee;

        return $this;
    }

    /**
     * The cuisines this shop serves, by slug.
     *
     * `facets.cuisine` holds the same list but translated for display by
     * RestaurantNormalizer, so it cannot be matched against anything. These
     * are the raw names, which are what ?cuisine[]= takes and what
     * /api/shop_cuisines lists, so a client can tell which shops a cuisine
     * covers without asking the server again.
     *
     * @return string[]
     */
    #[SerializedName('cuisines')]
    #[Groups('restaurant_list')]
    public function getCuisineNames(): array
    {
        $names = [];

        foreach ($this->getServesCuisine() as $cuisine) {
            $names[] = $cuisine->getName();
        }

        return $names;
    }

    #[SerializedName('facets')]
    #[Groups('restaurant_list')]
    public function getFacets()
    {
        $facets = [
            'category' => [],
            'cuisine'  => [],
            'type'     => [],
        ];

        if ($this->isExclusive()) {
            $facets['category'][] = 'exclusive';
        }

        if ($this->isFeatured()) {
            $facets['category'][] = 'featured';
        }

        if ($this->isZeroWaste()) {
            $facets['category'][] = 'zero_waste';
        }

        foreach ($this->getServesCuisine() as $cuisine) {
            $facets['cuisine'][] = $cuisine->getName();
        }

        $facets['type'] = $this->getType();

        return $facets;
    }

    public function isZeroWaste()
    {
        return $this->isDepositRefundEnabled() || $this->isLoopeatEnabled();
    }

    public function getShopCuisines()
    {
        $isFoodEstablishment = FoodEstablishment::isValid($this->getType());

        if (!$isFoodEstablishment) {
            return [];
        }

        $cuisines = [];
        foreach($this->getServesCuisine() as $c) {
            $cuisines[] = $c->getName();
        }

        return $cuisines;
    }

    public function getShopCategories()
    {
        $categories = [];

        if ($this->isFeatured()) {
            $categories[] = 'featured';
        }

        if ($this->isExclusive()) {
            $categories[] = 'exclusive';
        }

        if ($this->isDepositRefundEnabled() || $this->isLoopeatEnabled()) {
            $categories[] = 'zerowaste';
        }

        return $categories;
    }

    public function getShopType()
    {
        return self::getKeyForType($this->getType());
    }

    public function getRateLimitRangeDuration(): ?int
    {
        return $this->rateLimitRangeDuration;
    }

    public function setRateLimitRangeDuration(?int $rateLimitRangeDuration): LocalBusiness
    {
        $this->rateLimitRangeDuration = $rateLimitRangeDuration;
        return $this;
    }

    public function getRateLimitAmount(): ?int
    {
        return $this->rateLimitAmount;
    }

    public function setRateLimitAmount(?int $rateLimitAmount): LocalBusiness
    {
        $this->rateLimitAmount = $rateLimitAmount;
        return $this;
    }

    public function setOrdersRateLimiter(string $expression): LocalBusiness
    {
        [$amount, $timeWindow] = explode(':', $expression);

        if (!empty($amount) && !empty($timeWindow)) {
            $this->setRateLimitAmount(intval($amount));
            $this->setRateLimitRangeDuration(intval($timeWindow));
            return $this;
        }

        $this->setRateLimitAmount(null);
        $this->setRateLimitRangeDuration(null);
        return $this;
    }

    public function getOrdersRateLimiter(): string
    {
        return sprintf('%s:%s',
            $this->getRateLimitAmount(),
            $this->getRateLimitRangeDuration()
        );
    }

    public function isAutoAcceptOrdersEnabled(): bool
    {
        return $this->autoAcceptOrdersEnabled;
    }

    public function setAutoAcceptOrdersEnabled(bool $enabled): void
    {
        $this->autoAcceptOrdersEnabled = $enabled;
    }

    public function setPaygreenShopId(string $shopId): void
    {
        $this->paygreenShopId = $shopId;
    }

    public function getPaygreenShopId(): ?string
    {
        return $this->paygreenShopId;
    }

    public function supportsPaygreen(): bool
    {
        return null !== $this->getPaygreenShopId();
    }

    public function setBillingMethod(string $billingMethod): void
    {
        $this->billingMethod = $billingMethod;
    }

    public function getBillingMethod(): string
    {
        return $this->billingMethod;
    }

    public function setPaymentGateway(string $paymentGateway): void
    {
        $this->paymentGateway = $paymentGateway;
    }

    public function getPaymentGateway(): string
    {
        return $this->paymentGateway;
    }

    public function hasFeaturedPromotion(): bool
    {
        foreach ($this->getPromotions() as $promotion) {
            if ($promotion->isFeatured()) {
                return true;
            }
            if ($promotion->isCouponBased()) {
                foreach ($promotion->getCoupons() as $coupon) {
                    if ($coupon->isFeatured()) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function getFeaturedPromotion(): PromotionInterface|PromotionCouponInterface|null
    {
        foreach ($this->getPromotions() as $promotion) {
            if ($promotion->isFeatured()) {
                return $promotion;
            }
            if ($promotion->isCouponBased()) {
                foreach ($promotion->getCoupons() as $coupon) {
                    if ($coupon->isFeatured()) {
                        return $coupon;
                    }
                }
            }
        }

        return null;
    }

    public function isPawapayEnabled(): bool
    {
        return $this->pawapayEnabled;
    }

    public function setPawapayEnabled($enabled = true)
    {
        $this->pawapayEnabled = $enabled;
    }

    public function getZeltyApiKey(): ?string
    {
        return $this->zeltyApiKey;
    }

    public function setZeltyApiKey(?string $zeltyApiKey): void
    {
        $this->zeltyApiKey = $zeltyApiKey;
    }

    public function getMaskedZeltyApiKey(): ?string
    {
        if (!$this->hasZeltyApiKey()) {
            return null;
        }

        $length = strlen($this->zeltyApiKey);
        if ($length <= 8) {
            return str_repeat('•', $length);
        }

        return '••••••••••••' . substr($this->zeltyApiKey, -4);
    }

    public function hasZeltyApiKey(): bool
    {
        return null !== $this->zeltyApiKey && '' !== $this->zeltyApiKey;
    }

    public function getZeltyRestaurantId(): ?int
    {
        return $this->zeltyRestaurantId;
    }

    public function setZeltyRestaurantId(?int $zeltyRestaurantId): void
    {
        $this->zeltyRestaurantId = $zeltyRestaurantId;
    }

    public function getZeltyDeliveryFeeDishId(): ?int
    {
        return $this->zeltyDeliveryFeeDishId;
    }

    public function setZeltyDeliveryFeeDishId(?int $zeltyDeliveryFeeDishId): void
    {
        $this->zeltyDeliveryFeeDishId = $zeltyDeliveryFeeDishId;
    }

    /**
     * Always a usable value: shops that never picked one get the default.
     */
    public function getZeltyTransactionMethod(): string
    {
        return $this->zeltyTransactionMethod ?: self::DEFAULT_ZELTY_TRANSACTION_METHOD;
    }

    public function setZeltyTransactionMethod(?string $zeltyTransactionMethod): void
    {
        $this->zeltyTransactionMethod = $zeltyTransactionMethod ?: null;
    }

    public function isZeltyOrdersEnabled(): bool
    {
        return $this->zeltyOrdersEnabled;
    }

    public function setZeltyOrdersEnabled(bool $enabled): void
    {
        $this->zeltyOrdersEnabled = $enabled;
    }

    public function getDayOfWeekAddresses()
    {
        return $this->dayOfWeekAddresses;
    }

    public function addDayOfWeekAddress(DayOfWeekAddress $dayOfWeekAddress)
    {
        $dayOfWeekAddress->setRestaurant($this);

        $this->dayOfWeekAddresses->add($dayOfWeekAddress);
    }

    public function removeDayOfWeekAddress(DayOfWeekAddress $dayOfWeekAddress)
    {
        if ($this->dayOfWeekAddresses->contains($dayOfWeekAddress)) {
            $this->dayOfWeekAddresses->removeElement($dayOfWeekAddress);
        }
    }

    public function addAddressForDayOfWeek(string $daysOfWeek, Address $address)
    {
        $dayOfWeekAddress = new DayOfWeekAddress();
        $dayOfWeekAddress->setRestaurant($this);
        $dayOfWeekAddress->setAddress($address);
        $dayOfWeekAddress->setDaysOfWeek($daysOfWeek);

        $this->dayOfWeekAddresses->add($dayOfWeekAddress);
    }

    public function getDayOfWeekDeliveryPerimeterExpressions()
    {
        return $this->dayOfWeekDeliveryPerimeterExpressions;
    }

    public function addDayOfWeekDeliveryPerimeterExpression(DayOfWeekDeliveryPerimeterExpression $entry): void
    {
        $entry->setRestaurant($this);

        $this->dayOfWeekDeliveryPerimeterExpressions->add($entry);
    }

    public function removeDayOfWeekDeliveryPerimeterExpression(DayOfWeekDeliveryPerimeterExpression $entry): void
    {
        $this->dayOfWeekDeliveryPerimeterExpressions->removeElement($entry);
    }

    protected function resolveDeliveryPerimeterExpression(): string
    {
        return DeliveryPerimeterExpressionResolver::resolve($this);
    }

    /**
     * The tags of a restaurant are applied to the tasks of its orders.
     * They are meant for the dispatchers, not for the customers.
     *
     * Overrides TaggableTrait::getTags() to drop its serialization groups.
     * Restaurants are normalized with the "order" group in public endpoints,
     * which would expose the tags, and in the API, the "tags" key of a
     * restaurant already holds its cuisines (see RestaurantNormalizer).
     */
    public function getTags(): array
    {
        if (is_callable($this->tagsCallable)) {
            $this->tags = call_user_func($this->tagsCallable);
            $this->tagsCallable = null;
        }

        return $this->tags;
    }
}
