<?php

namespace Tests\AppBundle\Entity;

use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\Organization;
use AppBundle\Entity\Store;
use PHPUnit\Framework\TestCase;

/**
 * @see https://github.com/coopcycle/coopcycle-web/issues/5347
 */
class DeliveryFormTest extends TestCase
{
    public function testCreateDeliveryWithoutStoreKeepsDeliveryStandalone(): void
    {
        $deliveryForm = new DeliveryForm();

        $this->assertNull($deliveryForm->getStore());

        $delivery = $deliveryForm->createDelivery();

        $this->assertNull($delivery->getStore());
    }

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
}
