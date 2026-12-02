<?php

namespace Tests\AppBundle\Entity;

use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\Organization;
use AppBundle\Entity\Store;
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
}
