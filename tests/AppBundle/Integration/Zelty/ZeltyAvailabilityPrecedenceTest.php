<?php

namespace Tests\AppBundle\Integration\Zelty;

use ApiPlatform\Metadata\Post;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductRepository;
use AppBundle\Integration\Zelty\Dto\ZeltyDishWebhookPayload;
use AppBundle\Integration\Zelty\Dto\ZeltyOverrideWebhookPayload;
use AppBundle\Integration\Zelty\ZeltyActivityRecorder;
use AppBundle\Integration\Zelty\ZeltyDishWebhookProcessor;
use AppBundle\Integration\Zelty\ZeltyOverrideWebhookDenormalizer;
use AppBundle\Integration\Zelty\ZeltyOverrideWebhookProcessor;
use AppBundle\Integration\Zelty\ZeltyRestaurantResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Zelty can withhold an item for several unrelated reasons at once, each
 * arriving on its own webhook: disabled brand-wide, sold out, disabled at
 * this restaurant only, deleted. They used to share a single `enabled`
 * boolean with no memory of each other, so whichever event came last won —
 * a restock switched a deliberately disabled dish back on.
 */
class ZeltyAvailabilityPrecedenceTest extends TestCase
{
    private const OURS = 4551;
    private const SOMEONE_ELSES = 9999;

    public function testARestockDoesNotReviveAnAdministrativelyDisabledDish(): void
    {
        $product = $this->product('Burger');

        // The restaurant turns the dish off...
        $this->dishEvent($product, 'dish.update', ['dishes' => [['id' => 247571, 'disable' => true]]]);
        $this->assertFalse($product->isEnabled());

        // ...then stock comes back in. The dish is still switched off.
        $this->dishEvent($product, 'dish.availability_update', ['id_dish' => 247571, 'outofstock' => false]);

        $this->assertFalse(
            $product->isEnabled(),
            'a restock must not undo a disable the restaurant made deliberately'
        );
    }

    public function testEnablingDoesNotPutAnOutOfStockDishBackOnSale(): void
    {
        $product = $this->product('Burger');

        $this->dishEvent($product, 'dish.availability_update', ['id_dish' => 247571, 'outofstock' => true]);
        $this->dishEvent($product, 'dish.update', ['dishes' => [['id' => 247571, 'disable' => false]]]);

        $this->assertFalse($product->isEnabled(), 'still sold out');
    }

    public function testClearingEveryReasonPutsTheDishBackOnSale(): void
    {
        $product = $this->product('Burger');

        $this->dishEvent($product, 'dish.update', ['dishes' => [['id' => 247571, 'disable' => true]]]);
        $this->dishEvent($product, 'dish.availability_update', ['id_dish' => 247571, 'outofstock' => true]);
        $this->assertFalse($product->isEnabled());

        $this->dishEvent($product, 'dish.availability_update', ['id_dish' => 247571, 'outofstock' => false]);
        $this->assertFalse($product->isEnabled(), 'one reason cleared, the other still holds');

        $this->dishEvent($product, 'dish.update', ['dishes' => [['id' => 247571, 'disable' => false]]]);
        $this->assertTrue($product->isEnabled());
    }

    public function testADeletedDishIsNotResurrectedByALaterUpdate(): void
    {
        $product = $this->product('Burger');

        $this->dishEvent($product, 'dish.delete', ['dishes' => [['id' => 247571]]]);
        $this->dishEvent($product, 'dish.update', ['dishes' => [['id' => 247571, 'disable' => false]]]);

        $this->assertFalse($product->isEnabled());
    }

    public function testARestaurantOverrideDisablesOnlyThatRestaurantsProduct(): void
    {
        $product = $this->product('Burger');

        $this->override($product, [
            'event_name'    => 'dish_override.update',
            'restaurant_id' => self::OURS,
            'data'          => ['id_dish' => 247571, 'id_restaurant' => self::OURS, 'disable' => true],
        ]);

        $this->assertFalse($product->isEnabled());
    }

    public function testAnOverrideForAnotherLocationIsIgnored(): void
    {
        $product = $this->product('Burger');

        $response = $this->override($product, [
            'event_name'    => 'dish_override.update',
            'restaurant_id' => self::SOMEONE_ELSES,
            'data'          => ['id_dish' => 247571, 'id_restaurant' => self::SOMEONE_ELSES, 'disable' => true],
        ]);

        $this->assertSame(['status' => 'ignored'], json_decode($response->getContent(), true));
        $this->assertTrue($product->isEnabled());
    }

    /**
     * Zelty documents the envelope's restaurant_id as null for a subscription
     * made with a brand API key, and says to read the identifiers in data.
     */
    public function testTheRestaurantIsReadFromDataWhenTheEnvelopeHasNone(): void
    {
        $product = $this->product('Burger');

        $this->override($product, [
            'event_name'    => 'dish_override.update',
            'restaurant_id' => null,
            'data'          => ['id_dish' => 247571, 'id_restaurant' => self::OURS, 'disable' => true],
        ]);

        $this->assertFalse($product->isEnabled());
    }

    public function testAnOverrideWithoutADisableValueChangesNothing(): void
    {
        $product = $this->product('Burger');

        // disable is nullable by spec: null means no override is set on it,
        // which is not the same as "not disabled".
        $response = $this->override($product, [
            'event_name'    => 'dish_override.update',
            'restaurant_id' => self::OURS,
            'data'          => ['id_dish' => 247571, 'id_restaurant' => self::OURS, 'price' => 1500, 'disable' => null],
        ]);

        $this->assertSame(['status' => 'ignored'], json_decode($response->getContent(), true));
        $this->assertTrue($product->isEnabled());
    }

    public function testAMenuOverrideIsReadFromItsOwnIdField(): void
    {
        $product = $this->product('Formule midi');

        $this->override($product, [
            'event_name'    => 'menu_override.update',
            'restaurant_id' => self::OURS,
            'data'          => ['id_menu' => 1002, 'id_restaurant' => self::OURS, 'disable' => true],
        ]);

        $this->assertFalse($product->isEnabled());
    }

    public function testLiftingAnOverrideDoesNotOverrideTheOtherReasons(): void
    {
        $product = $this->product('Burger');

        $this->dishEvent($product, 'dish.availability_update', ['id_dish' => 247571, 'outofstock' => true]);
        $this->override($product, [
            'event_name'    => 'dish_override.update',
            'restaurant_id' => self::OURS,
            'data'          => ['id_dish' => 247571, 'id_restaurant' => self::OURS, 'disable' => false],
        ]);

        $this->assertFalse($product->isEnabled(), 'the override is lifted but it is still sold out');
    }

    private function dishEvent(Product $product, string $eventName, array $data): void
    {
        $repository = $this->createMock(ProductRepository::class);
        $repository->method('findByZeltyItemId')->willReturn($product);

        $processor = new ZeltyDishWebhookProcessor(
            $repository,
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(ZeltyActivityRecorder::class),
            $this->resolver()
        );

        $processor->process(
            new ZeltyDishWebhookPayload(eventName: $eventName, restaurantId: self::OURS, data: $data),
            new Post()
        );
    }

    private function override(Product $product, array $body)
    {
        $payload = (new ZeltyOverrideWebhookDenormalizer())
            ->denormalize($body, ZeltyOverrideWebhookPayload::class);

        $repository = $this->createMock(ProductRepository::class);
        $repository->method('findByZeltyItemId')->willReturn($product);

        $processor = new ZeltyOverrideWebhookProcessor(
            $repository,
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(ZeltyActivityRecorder::class),
            $this->resolver()
        );

        return $processor->process($payload, new Post());
    }

    private function resolver(): ZeltyRestaurantResolver
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyRestaurantId(self::OURS);

        $resolver = $this->createMock(ZeltyRestaurantResolver::class);
        $resolver->method('resolve')->willReturnCallback(
            fn (?int $id) => $id === self::OURS ? $restaurant : null
        );
        $resolver->method('mayFallBackToUnscopedLookup')->willReturn(false);

        return $resolver;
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
