<?php

declare(strict_types=1);

namespace Tests\AppBundle\Controller;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\ProductVariant;
use AppBundle\Fixtures\DatabasePurger;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\Order\OrderFactory;
use AppBundle\Sylius\Order\OrderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Hashids\Hashids;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Re-ordering copies the items of a previous order into a new cart.
 *
 * The items used to be copied with a shallow `clone`, so the copy shared the
 * adjustments collection of the original item. Processing the new cart removed
 * the options & taxes adjustments from that collection, and orphan removal
 * deleted them from the previous order, which then showed no options anymore.
 */
class OrderControllerReorderTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();

        $container = self::getContainer();

        $dbPurger = $container->get(DatabasePurger::class);
        $dbPurger->purge();
        $dbPurger->resetSequences();

        $container->get('fidry_alice_data_fixtures.loader.doctrine')->load([
            __DIR__.'/../../../fixtures/ORM/sylius_channels.yml',
            __DIR__.'/../../../fixtures/ORM/sylius_locales.yml',
            __DIR__.'/../../../fixtures/ORM/payment_methods.yml',
            __DIR__.'/../../../fixtures/ORM/products.yml',
            __DIR__.'/../../../fixtures/ORM/restaurants.yml',
        ]);

        $container->get(UserManipulator::class)
            ->create('bob', 'password123', 'bob@example.org', true, false);
    }

    public function testReorderKeepsTheAdjustmentsOfThePreviousOrder(): void
    {
        $order = $this->createOrderWithOption();

        $itemId = $order->getItems()->first()->getId();

        $adjustmentsBefore = $this->fetchAdjustments($itemId);
        $unitsBefore = $this->countUnits($itemId);

        $this->assertContains(
            [AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, '1 × Pepperoni'],
            array_map(fn ($a) => [$a['type'], $a['label']], $adjustmentsBefore)
        );
        $this->assertSame(2, $unitsBefore);

        $hashids = new Hashids(self::getContainer()->getParameter('secret'), 16);

        $this->client->request('GET', sprintf('/order/%s/reorder', $hashids->encode($order->getId())));

        $this->assertResponseRedirects();

        $this->assertSame($adjustmentsBefore, $this->fetchAdjustments($itemId));
        $this->assertSame($unitsBefore, $this->countUnits($itemId));

        // The new cart has its own copy of the item, with its own options
        $cartItems = $this->getConnection()->fetchAllAssociative(
            'SELECT id, quantity FROM sylius_order_item WHERE order_id <> :order_id',
            ['order_id' => $order->getId()]
        );

        $this->assertCount(1, $cartItems);
        $this->assertNotSame($itemId, $cartItems[0]['id']);
        $this->assertSame(2, $cartItems[0]['quantity']);
        $this->assertSame(2, $this->countUnits($cartItems[0]['id']));
        $this->assertContains(
            [AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, '1 × Pepperoni'],
            array_map(fn ($a) => [$a['type'], $a['label']], $this->fetchAdjustments($cartItems[0]['id']))
        );
    }

    private function createOrderWithOption(): OrderInterface
    {
        $container = self::getContainer();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get(EntityManagerInterface::class);

        $user = $container->get(UserManagerInterface::class)->findUserByUsername('bob');
        $restaurant = $entityManager->getRepository(LocalBusiness::class)->findOneBy(['name' => 'Nodaiwa']);
        $variant = $entityManager->getRepository(ProductVariant::class)->findOneBy(['code' => 'PIZZA_PEPPERONI']);

        $order = $container->get(OrderFactory::class)->createForRestaurant($restaurant);
        $order->setCustomer($user->getCustomer());

        $item = $container->get('sylius.factory.order_item')->createNew();
        $item->setVariant($variant);
        $item->setUnitPrice($variant->getPrice());
        $container->get('sylius.order_item_quantity_modifier')->modify($item, 2);

        $order->addItem($item);

        $container->get('sylius.order_processing.order_processor.composite')->process($order);

        $order->setState(OrderInterface::STATE_NEW);

        $entityManager->persist($order);
        $entityManager->flush();

        $this->client->loginUser($user, 'web');

        return $order;
    }

    private function getConnection()
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function fetchAdjustments(int $itemId): array
    {
        return $this->getConnection()->fetchAllAssociative(
            'SELECT id, type, label, amount FROM sylius_adjustment WHERE order_item_id = :item_id ORDER BY id',
            ['item_id' => $itemId]
        );
    }

    private function countUnits(int $itemId): int
    {
        return (int) $this->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM sylius_order_item_unit WHERE order_item_id = :item_id',
            ['item_id' => $itemId]
        );
    }
}
