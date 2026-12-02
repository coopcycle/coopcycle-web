<?php

namespace AppBundle\Entity;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiFilter;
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
    private $withVehicle = false;
    private $withWeight = false;
    private $showHomepage = false;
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
    public function getWithVehicle()
    {
        return $this->withVehicle;
    }

    /**
     * @param mixed $withVehicle
     *
     * @return self
     */
    public function setWithVehicle($withVehicle)
    {
        $this->withVehicle = $withVehicle;

        return $this;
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

    /**
     * Get the value of submissions
     */
    public function getSubmissions()
    {
        return $this->submissions;
    }
}
