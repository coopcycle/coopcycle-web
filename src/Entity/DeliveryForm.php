<?php

namespace AppBundle\Entity;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiFilter;
use AppBundle\Entity\Delivery\PricingRuleSet;
use Doctrine\Common\Collections\ArrayCollection;
use Gedmo\Timestampable\Traits\Timestampable;

/**
 * A form to order deliveries, to be embedded anywhere.
 */
#[ApiResource(
    operations: [
        new Delete(security: 'is_granted(\'ROLE_ADMIN\')'),
        new Post(security: 'is_granted(\'ROLE_ADMIN\')'),
        new GetCollection(security: 'is_granted(\'ROLE_ADMIN\')')
    ]
)]
class DeliveryForm
{
    use Timestampable;

    private $id;
    private ?string $name = null;
    private $pricingRuleSet;
    private $timeSlot;
    private $packageSet;
    private ?Store $store = null;
    private ?string $bannerContent = null;
    private $withWeight = false;
    private $showHomepage = false;

    /**
     * When a store is configured, each of these says whether the form uses its
     * own setting (true) or the store's (false).
     *
     * New forms inherit everything from their store; forms that existed before
     * inheritance was introduced were migrated with every flag set, so that
     * they keep using their own settings.
     *
     * Without a store, the flags are ignored and the form's own settings apply.
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5432
     */
    private bool $overridePricingRuleSet = false;
    private bool $overrideTimeSlot = false;
    private bool $overridePackageSet = false;
    private bool $overrideWithWeight = false;
    private $submissions;

    public function __construct()
    {
        $this->submissions = new ArrayCollection();
    }

    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getPricingRuleSet()
    {
        return $this->pricingRuleSet;
    }

    /**
     * @param mixed $pricingRuleSet
     *
     * @return self
     */
    public function setPricingRuleSet($pricingRuleSet)
    {
        $this->pricingRuleSet = $pricingRuleSet;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getTimeSlot()
    {
        return $this->timeSlot;
    }

    /**
     * @param mixed $timeSlot
     *
     * @return self
     */
    public function setTimeSlot($timeSlot)
    {
        $this->timeSlot = $timeSlot;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getPackageSet()
    {
        return $this->packageSet;
    }

    /**
     * @param mixed $packageSet
     *
     * @return self
     */
    public function setPackageSet($packageSet)
    {
        $this->packageSet = $packageSet;

        return $this;
    }

    /**
     * The store the deliveries created through this form are attached to.
     *
     * When null (the default, and the only possible value before stores could
     * be configured on a form), the deliveries stay standalone.
     */
    public function getStore(): ?Store
    {
        return $this->store;
    }

    public function setStore(?Store $store): self
    {
        $this->store = $store;

        return $this;
    }

    /**
     * A free-form message shown above the form, written in Markdown.
     *
     * Meant for instructions the customer must read before filling the form in,
     * such as what the form may not be used for and who to call instead.
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5348
     */
    public function getBannerContent(): ?string
    {
        return $this->bannerContent;
    }

    public function setBannerContent(?string $bannerContent): self
    {
        $this->bannerContent = $bannerContent;

        return $this;
    }

    public function hasBannerContent(): bool
    {
        return null !== $this->bannerContent && '' !== trim($this->bannerContent);
    }

    /**
     * Creates an empty delivery, attached to the store configured on this form
     * if there is one.
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5347
     */
    public function createDelivery(): Delivery
    {
        $delivery = Delivery::create();

        if (null !== $this->store) {
            $delivery->setStore($this->store);
        }

        return $delivery;
    }

    /**
     * @return mixed
     */
    public function getWithWeight()
    {
        return $this->withWeight;
    }

    /**
     * @param mixed $withWeight
     *
     * @return self
     */
    public function setWithWeight($withWeight)
    {
        $this->withWeight = $withWeight;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getShowHomepage()
    {
        return $this->showHomepage;
    }

    /**
     * @param mixed $showHomepage
     *
     * @return self
     */
    public function setShowHomepage($showHomepage)
    {
        $this->showHomepage = $showHomepage;

        return $this;
    }

    public function isOverridePricingRuleSet(): bool
    {
        return $this->overridePricingRuleSet;
    }

    public function setOverridePricingRuleSet(bool $overridePricingRuleSet): self
    {
        $this->overridePricingRuleSet = $overridePricingRuleSet;

        return $this;
    }

    public function isOverrideTimeSlot(): bool
    {
        return $this->overrideTimeSlot;
    }

    public function setOverrideTimeSlot(bool $overrideTimeSlot): self
    {
        $this->overrideTimeSlot = $overrideTimeSlot;

        return $this;
    }

    public function isOverridePackageSet(): bool
    {
        return $this->overridePackageSet;
    }

    public function setOverridePackageSet(bool $overridePackageSet): self
    {
        $this->overridePackageSet = $overridePackageSet;

        return $this;
    }

    public function isOverrideWithWeight(): bool
    {
        return $this->overrideWithWeight;
    }

    public function setOverrideWithWeight(bool $overrideWithWeight): self
    {
        $this->overrideWithWeight = $overrideWithWeight;

        return $this;
    }

    /**
     * Whether the given setting comes from the store rather than from the form.
     */
    private function inheritsFromStore(bool $override): bool
    {
        return null !== $this->store && !$override;
    }

    /**
     * The settings the form actually runs with: the store's when one is
     * configured and the setting is not overridden, the form's own otherwise.
     *
     * Use these, not the plain getters, anywhere the form is put to use; the
     * plain getters only expose what is stored on the form itself.
     */
    public function getEffectivePricingRuleSet(): ?PricingRuleSet
    {
        return $this->inheritsFromStore($this->overridePricingRuleSet) ?
            $this->store->getPricingRuleSet() : $this->pricingRuleSet;
    }

    public function getEffectiveTimeSlot(): ?TimeSlot
    {
        return $this->inheritsFromStore($this->overrideTimeSlot) ?
            $this->store->getTimeSlot() : $this->timeSlot;
    }

    public function getEffectivePackageSet(): ?PackageSet
    {
        return $this->inheritsFromStore($this->overridePackageSet) ?
            $this->store->getPackageSet() : $this->packageSet;
    }

    public function getEffectiveWithWeight(): bool
    {
        return (bool) ($this->inheritsFromStore($this->overrideWithWeight) ?
            $this->store->isWeightRequired() : $this->withWeight);
    }

    /**
     * Get the value of submissions
     */
    public function getSubmissions()
    {
        return $this->submissions;
    }
}
