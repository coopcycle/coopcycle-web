<?php

namespace Tests\AppBundle\Entity;

use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\Organization;
use AppBundle\Entity\PackageSet;
use AppBundle\Entity\Store;
use AppBundle\Entity\TimeSlot;
use PHPUnit\Framework\TestCase;

class DeliveryFormTest extends TestCase
{
    /**
     * @see https://github.com/coopcycle/coopcycle-web/issues/5347
     */
    public function testCreateDeliveryWithoutStoreKeepsDeliveryStandalone(): void
    {
        $deliveryForm = new DeliveryForm();

        $this->assertNull($deliveryForm->getStore());

        $delivery = $deliveryForm->createDelivery();

        $this->assertNull($delivery->getStore());
    }

    /**
     * @see https://github.com/coopcycle/coopcycle-web/issues/5347
     */
    public function testCreateDeliveryAttachesTheConfiguredStore(): void
    {
        $organization = new Organization();
        $organization->setName('Acme');

        $store = new Store();
        $store->setName('Acme');
        $store->setOrganization($organization);

        $deliveryForm = new DeliveryForm();
        $deliveryForm->setStore($store);

        $delivery = $deliveryForm->createDelivery();

        $this->assertSame($store, $delivery->getStore());

        // Delivery::setStore() propagates the organization to the tasks
        foreach ($delivery->getTasks() as $task) {
            $this->assertSame($organization, $task->getOrganization());
        }
    }

    /**
     * The template only renders the banner when there is something to show,
     * and a textarea the admin emptied out comes back as whitespace, not null.
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5348
     */
    public function testHasBannerContent(): void
    {
        $deliveryForm = new DeliveryForm();

        $this->assertNull($deliveryForm->getBannerContent());
        $this->assertFalse($deliveryForm->hasBannerContent());

        $deliveryForm->setBannerContent("  \n  ");
        $this->assertFalse($deliveryForm->hasBannerContent());

        $deliveryForm->setBannerContent('### Please read');
        $this->assertTrue($deliveryForm->hasBannerContent());
        $this->assertSame('### Please read', $deliveryForm->getBannerContent());
    }

    private function createStore(): Store
    {
        $store = new Store();
        $store->setName('Acme');
        $store->setPricingRuleSet(new PricingRuleSet());
        $store->setTimeSlot(new TimeSlot());
        $store->setPackageSet(new PackageSet());
        $store->setWeightRequired(true);

        return $store;
    }

    private function createDeliveryFormWithOwnSettings(): DeliveryForm
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setPricingRuleSet(new PricingRuleSet());
        $deliveryForm->setTimeSlot(new TimeSlot());
        $deliveryForm->setPackageSet(new PackageSet());
        $deliveryForm->setWithWeight(false);

        return $deliveryForm;
    }

    /**
     * @see https://github.com/coopcycle/coopcycle-web/issues/5432
     */
    public function testWithoutStoreUsesOwnSettingsWhateverTheFlags(): void
    {
        $deliveryForm = $this->createDeliveryFormWithOwnSettings();

        $this->assertFalse($deliveryForm->isOverridePricingRuleSet());

        $this->assertSame($deliveryForm->getPricingRuleSet(), $deliveryForm->getEffectivePricingRuleSet());
        $this->assertSame($deliveryForm->getTimeSlot(), $deliveryForm->getEffectiveTimeSlot());
        $this->assertSame($deliveryForm->getPackageSet(), $deliveryForm->getEffectivePackageSet());
        $this->assertFalse($deliveryForm->getEffectiveWithWeight());
    }

    /**
     * @see https://github.com/coopcycle/coopcycle-web/issues/5432
     */
    public function testWithStoreInheritsEverythingByDefault(): void
    {
        $store = $this->createStore();

        $deliveryForm = $this->createDeliveryFormWithOwnSettings();
        $deliveryForm->setStore($store);

        $this->assertSame($store->getPricingRuleSet(), $deliveryForm->getEffectivePricingRuleSet());
        $this->assertSame($store->getTimeSlot(), $deliveryForm->getEffectiveTimeSlot());
        $this->assertSame($store->getPackageSet(), $deliveryForm->getEffectivePackageSet());
        $this->assertTrue($deliveryForm->getEffectiveWithWeight());
    }

    /**
     * @see https://github.com/coopcycle/coopcycle-web/issues/5432
     */
    public function testWithStoreOverridesSettingsOneByOne(): void
    {
        $store = $this->createStore();

        $deliveryForm = $this->createDeliveryFormWithOwnSettings();
        $deliveryForm->setStore($store);
        $deliveryForm->setOverridePricingRuleSet(true);
        $deliveryForm->setOverrideWithWeight(true);

        $this->assertSame($deliveryForm->getPricingRuleSet(), $deliveryForm->getEffectivePricingRuleSet());
        $this->assertSame($store->getTimeSlot(), $deliveryForm->getEffectiveTimeSlot());
        $this->assertSame($store->getPackageSet(), $deliveryForm->getEffectivePackageSet());
        $this->assertFalse($deliveryForm->getEffectiveWithWeight());
    }

    /**
     * An inherited empty setting stays empty, rather than falling back to the
     * form's own value.
     *
     * @see https://github.com/coopcycle/coopcycle-web/issues/5432
     */
    public function testInheritedEmptySettingStaysEmpty(): void
    {
        $store = new Store();
        $store->setName('Acme');

        $deliveryForm = $this->createDeliveryFormWithOwnSettings();
        $deliveryForm->setStore($store);

        $this->assertNull($deliveryForm->getEffectivePricingRuleSet());
        $this->assertNull($deliveryForm->getEffectiveTimeSlot());
        $this->assertNull($deliveryForm->getEffectivePackageSet());
    }
}
