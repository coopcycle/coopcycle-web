<?php

namespace Tests\AppBundle\Integration\Zelty;

use ApiPlatform\Metadata\Post;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductRepository;
use AppBundle\Integration\Zelty\Dto\ZeltyDishWebhookPayload;
use AppBundle\Integration\Zelty\ZeltyActivityRecorder;
use AppBundle\Integration\Zelty\ZeltyDishWebhookProcessor;
use AppBundle\Integration\Zelty\ZeltyRestaurantResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Zelty broadcasts its webhooks brand-wide — every dish event fired at any
 * location of a chain reaches every integration of that brand — and the
 * dish/menu/option endpoints carry no restaurant in their URL.
 *
 * The processors used to ignore the envelope's restaurant_id entirely and look
 * the product up by Zelty id across the whole instance, so a dish marked out
 * of stock at one location disabled it on another location's CoopCycle menu.
 */
class ZeltyWebhookScopingTest extends TestCase
{
    private const OURS = 4551;
    private const SOMEONE_ELSES = 9999;

    public function testAnEventFromAnotherLocationOfTheBrandIsIgnored(): void
    {
        $product = $this->product('Burger');

        $response = $this->process(
            new ZeltyDishWebhookPayload(
                eventName: 'dish.availability_update',
                restaurantId: self::SOMEONE_ELSES,
                data: ['id_dish' => 247571, 'outofstock' => true],
            ),
            $product
        );

        $this->assertSame(['status' => 'ignored'], json_decode($response->getContent(), true));
        $this->assertTrue($product->isEnabled(), 'another location must not disable our dish');
    }

    public function testAnEventForOurOwnShopIsApplied(): void
    {
        $product = $this->product('Burger');

        $this->process(
            new ZeltyDishWebhookPayload(
                eventName: 'dish.availability_update',
                restaurantId: self::OURS,
                data: ['id_dish' => 247571, 'outofstock' => true],
            ),
            $product
        );

        $this->assertFalse($product->isEnabled());
    }

    public function testTheProductLookupIsScopedToTheResolvedShop(): void
    {
        $product = $this->product('Burger');
        $restaurant = $this->restaurant(self::OURS);

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects($this->once())
            ->method('findByZeltyItemId')
            // the shop, not null: a bare id would match any brand sibling
            ->with('247571', $this->identicalTo($restaurant))
            ->willReturn($product);

        $this->buildProcessor($repository, $restaurant, false)->process(
            new ZeltyDishWebhookPayload(
                eventName: 'dish.availability_update',
                restaurantId: self::OURS,
                data: ['id_dish' => 247571, 'outofstock' => true],
            ),
            new Post()
        );
    }

    /**
     * Shops connected before zelty_restaurant_id existed have none, so every
     * event looks like another brand's. Ignoring them outright would stop
     * their catalog updates between the deploy and the backfill, so while any
     * shop is unmapped an unmatched event still takes the old instance-wide
     * path.
     */
    public function testUnmatchedEventStillAppliesWhileShopsAreNotBackfilled(): void
    {
        $product = $this->product('Burger');

        $response = $this->process(
            new ZeltyDishWebhookPayload(
                eventName: 'dish.availability_update',
                restaurantId: self::SOMEONE_ELSES,
                data: ['id_dish' => 247571, 'outofstock' => true],
            ),
            $product,
            resolvesTo: null,
            mayFallBack: true
        );

        $this->assertSame(['status' => 'success'], json_decode($response->getContent(), true));
        $this->assertFalse($product->isEnabled());
    }

    private function process(
        ZeltyDishWebhookPayload $payload,
        Product $product,
        ?LocalBusiness $resolvesTo = null,
        bool $mayFallBack = false
    ) {
        $restaurant = $resolvesTo ?? $this->restaurant(self::OURS);

        $repository = $this->createMock(ProductRepository::class);
        $repository->method('findByZeltyItemId')->willReturn($product);

        return $this->buildProcessor($repository, $restaurant, $mayFallBack)
            ->process($payload, new Post());
    }

    private function buildProcessor(
        ProductRepository $repository,
        ?LocalBusiness $resolvesTo,
        bool $mayFallBack
    ): ZeltyDishWebhookProcessor {
        $resolver = $this->createMock(ZeltyRestaurantResolver::class);
        $resolver->method('resolve')->willReturnCallback(
            fn (?int $id) => $id === self::OURS ? $resolvesTo : null
        );
        $resolver->method('mayFallBackToUnscopedLookup')->willReturn($mayFallBack);

        return new ZeltyDishWebhookProcessor(
            $repository,
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(ZeltyActivityRecorder::class),
            $resolver
        );
    }

    private function restaurant(int $zeltyRestaurantId): LocalBusiness
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyRestaurantId($zeltyRestaurantId);

        return $restaurant;
    }

    private function product(string $name): Product
    {
        $product = new Product();
        $product->setFallbackLocale('fr');
        $product->setCurrentLocale('fr');
        $product->setName($name);
        $product->setEnabled(true);

        return $product;
    }
}
