<?php

namespace AppBundle\Entity\Sylius;

use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiFilter;
use AppBundle\Api\Dto\CustomerInsightsDto;
use AppBundle\Api\Dto\CustomerRecommendationsDto;
use AppBundle\Api\State\CustomerInsightsProvider;
use AppBundle\Api\State\CustomerRecommendationsProvider;
use AppBundle\Entity\Address;
use AppBundle\Entity\LoopEat\CustomerCredentials;
use AppBundle\Entity\Edenred\CustomerCredentials as EdenredCustomerCredentials;
use AppBundle\Entity\Paygreen\CustomerDetails as PaygreenCustomerDetails;
use AppBundle\Entity\User;
use AppBundle\Sylius\Customer\CustomerInterface;
use AppBundle\Sylius\Order\OrderInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Sylius\Component\Customer\Model\Customer as BaseCustomer;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Annotation\SerializedName;
use Webmozart\Assert\Assert;
use AppBundle\Entity\Model\TaggableInterface;
use AppBundle\Entity\Model\TaggableTrait;

#[ApiResource(
    shortName: 'Customer',
    operations: [
        new Get(
            security: 'is_granted(\'ROLE_ADMIN\') or user.getCustomer() == object',
        ),
        new Get(
            uriTemplate: '/customers/{id}/insights',
            security: 'is_granted("ROLE_ADMIN")',
            provider: CustomerInsightsProvider::class,
            output: CustomerInsightsDto::class,
        ),
        new Get(
            uriTemplate: '/customers/{id}/recommendations',
            security: 'is_granted("ROLE_ADMIN") or user.getCustomer() == object',
            provider: CustomerRecommendationsProvider::class,
            output: CustomerRecommendationsDto::class,
        ),
        new Put(
            denormalizationContext: ['groups' => ['customer_update']],
            security: 'is_granted(\'ROLE_ADMIN\') or user.getCustomer() == object'
        )
    ],
    normalizationContext: ['groups' => ['customer']]
)]
class Customer extends BaseCustomer implements TaggableInterface, CustomerInterface
{
    use TaggableTrait;

    /** @var User */
    protected $user;

    /** @var Collection|OrderInterface[] */
    protected $orders;

    /** @var Address */
    protected $defaultAddress;

    /** @var Collection|Address[] */
    protected $addresses;

    protected ?CustomerCredentials $loopeatCredentials = null;

    protected ?EdenredCustomerCredentials $edenredCredentials = null;

    protected ?PaygreenCustomerDetails $paygreenDetails = null;

    protected ?string $referralCode = null;

    /**
     * The address with provider-specific aliasing stripped, so two accounts
     * reaching the same mailbox can be spotted -- see
     * AppBundle\Entity\Listener\CustomerListener, which keeps it in sync.
     *
     * Deliberately NOT unique and deliberately distinct from Sylius'
     * emailCanonical (a plain lowercase used for lookups): registering under
     * an alias of an existing account stays allowed, it just must not earn a
     * referral reward.
     */
    protected ?string $referralCanonicalEmail = null;

    protected int $successfulReferralCount = 0;

    public function __construct()
    {
        parent::__construct();

        $this->orders = new ArrayCollection();
        $this->addresses = new ArrayCollection();
    }

    /**
     * {@inheritdoc}
     */
    public function getOrders(): Collection
    {
        return $this->orders;
    }

    /**
     * {@inheritdoc}
     */
    public function getDefaultAddress(): ?Address
    {
        return $this->defaultAddress;
    }

    /**
     * {@inheritdoc}
     */
    public function setDefaultAddress(?Address $defaultAddress): void
    {
        $this->defaultAddress = $defaultAddress;

        if (null !== $defaultAddress) {
            $this->addAddress($defaultAddress);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function addAddress(Address $address): void
    {
        if (!$this->hasAddress($address)) {
            $this->addresses[] = $address;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function removeAddress(Address $address): void
    {
        $this->addresses->removeElement($address);
    }

    /**
     * {@inheritdoc}
     */
    public function hasAddress(Address $address): bool
    {
        return $this->addresses->contains($address);
    }

    /**
     * {@inheritdoc}
     */
    public function getAddresses(): Collection
    {
        return $this->addresses->filter(function (Address $address) {
            return !$address->isDeleted();
        });
    }

    /**
     * {@inheritdoc}
     */
    public function getUser(): ?UserInterface
    {
        return $this->user;
    }

    /**
     * {@inheritdoc}
     */
    public function setUser(?UserInterface $user): void
    {
        if ($this->user === $user) {
            return;
        }

        /** @var User|null $user */
        Assert::nullOrIsInstanceOf($user, User::class);

        $previousUser = $this->user;
        $this->user = $user;

        if ($previousUser instanceof User) {
            $previousUser->setCustomer(null);
        }

        if ($user instanceof User) {
            $user->setCustomer($this);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function hasUser(): bool
    {
        return null !== $this->user;
    }

    #[SerializedName('telephone')]
    public function getTelephone(): ?string
    {
        return $this->getPhoneNumber();
    }

    /**
     * @param PhoneNumber|string $telephone
     */
    #[SerializedName('telephone')]
    public function setTelephone($telephone)
    {
        if ($telephone instanceof PhoneNumber) {
            $this->setPhoneNumber(
                PhoneNumberUtil::getInstance()->format($telephone, PhoneNumberFormat::E164)
            );
        } else {
            $this->setPhoneNumber($telephone);
        }
    }

    public function getUsername(): string
    {
        if ($this->hasUser()) {
            return $this->getUser()->getUserIdentifier();
        }

        return $this->getFullName();
    }

    public function getLoopeatAccessToken()
    {
        if (null === $this->loopeatCredentials) {

            return null;
        }

        return $this->loopeatCredentials->getLoopeatAccessToken();
    }

    public function setLoopeatAccessToken($accessToken)
    {
        if (null === $this->loopeatCredentials) {

            $this->loopeatCredentials = new CustomerCredentials();
            $this->loopeatCredentials->setCustomer($this);
        }

        $this->loopeatCredentials->setLoopeatAccessToken($accessToken);
    }

    public function getLoopeatRefreshToken()
    {
        if (null === $this->loopeatCredentials) {

            return null;
        }

        return $this->loopeatCredentials->getLoopeatRefreshToken();
    }

    public function setLoopeatRefreshToken($refreshToken)
    {
        if (null === $this->loopeatCredentials) {

            $this->loopeatCredentials = new CustomerCredentials();
            $this->loopeatCredentials->setCustomer($this);
        }

        $this->loopeatCredentials->setLoopeatRefreshToken($refreshToken);
    }

    public function hasLoopEatCredentials(): bool
    {
        return null !== $this->loopeatCredentials && $this->loopeatCredentials->hasLoopEatCredentials();
    }

    public function clearLoopEatCredentials()
    {
        if (null === $this->loopeatCredentials) {

            return;
        }

        $this->loopeatCredentials->setCustomer(null);
        $this->loopeatCredentials = null;
    }

    public function setFullName(?string $fullName): void
    {
        $this->setFirstName($fullName);
        $this->setLastName('');
    }

    public function getEdenredCredentials(): ?EdenredCustomerCredentials
    {
        return $this->edenredCredentials;
    }

    public function hasEdenredCredentials(): bool
    {
        return null !== $this->edenredCredentials &&
            ($this->edenredCredentials->getAccessToken() !== null && $this->edenredCredentials->getRefreshToken() !== null);
    }

    public function setEdenredAccessToken($accessToken)
    {
        if (null === $this->edenredCredentials) {

            $this->edenredCredentials = new EdenredCustomerCredentials();
            $this->edenredCredentials->setCustomer($this);
        }

        $this->edenredCredentials->setAccessToken($accessToken);
    }

    public function setEdenredRefreshToken($refreshToken)
    {
        if (null === $this->edenredCredentials) {

            $this->edenredCredentials = new EdenredCustomerCredentials();
            $this->edenredCredentials->setCustomer($this);
        }

        $this->edenredCredentials->setRefreshToken($refreshToken);
    }

    public function clearEdenredCredentials()
    {
        if (null === $this->edenredCredentials) {

            return;
        }

        $this->edenredCredentials->setCustomer(null);
        $this->edenredCredentials = null;
    }

    public function setPaygreenBuyerId(string $buyerId)
    {
        if (null === $this->paygreenDetails) {

            $this->paygreenDetails = new PaygreenCustomerDetails();
            $this->paygreenDetails->setCustomer($this);
        }

        $this->paygreenDetails->setBuyerId($buyerId);
    }

    public function getPaygreenBuyerId(): ?string
    {
        if (null === $this->paygreenDetails) {

            return null;
        }

        return $this->paygreenDetails->getBuyerId();
    }

    public function hasPaygreenBuyerId(): bool
    {
        return null !== $this->getPaygreenBuyerId();
    }

    public function getReferralCode(): ?string
    {
        return $this->referralCode;
    }

    public function setReferralCode(?string $referralCode): void
    {
        $this->referralCode = $referralCode;
    }

    public function getReferralCanonicalEmail(): ?string
    {
        return $this->referralCanonicalEmail;
    }

    public function setReferralCanonicalEmail(?string $referralCanonicalEmail): void
    {
        $this->referralCanonicalEmail = $referralCanonicalEmail;
    }

    public function getSuccessfulReferralCount(): int
    {
        return $this->successfulReferralCount;
    }

    public function incrementSuccessfulReferralCount(): void
    {
        $this->successfulReferralCount++;
    }
}
