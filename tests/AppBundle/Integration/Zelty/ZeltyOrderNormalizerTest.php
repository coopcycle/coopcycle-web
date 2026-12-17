<?php

namespace Tests\AppBundle\Integration\Zelty;

use AppBundle\DataType\TsRange;
use AppBundle\Entity\Address;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\OrderItem;
use AppBundle\Entity\Sylius\OrderTimeline;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductOption;
use AppBundle\Entity\Sylius\ProductOptionValue;
use AppBundle\Entity\Sylius\ProductVariant;
use AppBundle\Integration\Zelty\ZeltyOrderNormalizer;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Utils\OrderTimelineCalculator;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

class ZeltyOrderNormalizerTest extends TestCase
{
    private ZeltyOrderNormalizer $normalizer;

    private OrderTimelineCalculator&\PHPUnit\Framework\MockObject\MockObject $timelineCalculator;

    protected function setUp(): void
    {
        $this->timelineCalculator = $this->createMock(OrderTimelineCalculator::class);
        $this->normalizer = new ZeltyOrderNormalizer($this->timelineCalculator);
    }

    public function testNormalizesBasicOrderPayload(): void
    {
        $shippedAt = new \DateTime('2026-07-01T12:00:00+02:00');

        $customer = $this->createMock(Customer::class);
        $customer->method('getId')->willReturn(42);
        $customer->method('getFirstName')->willReturn('Jean');
        $customer->method('getLastName')->willReturn('Dupont');
        $customer->method('getEmail')->willReturn('jean@example.com');
        $customer->method('getTelephone')->willReturn('+33612345678');

        $address = $this->createMock(Address::class);
        $address->method('getName')->willReturn('Chez Jean');
        $address->method('getStreetAddress')->willReturn('12 rue de la Paix');
        $address->method('getPostalCode')->willReturn('75001');
        $address->method('getAddressLocality')->willReturn('Paris');

        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1269330', 'zelty_internal_id' => '1269330']);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1269330_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(new ArrayCollection());

        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(600);
        $item->method('getQuantity')->willReturn(1);

        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(751);
        $order->method('getNumber')->willReturn('QF12345678');
        $order->method('getPickupExpectedAt')->willReturn($shippedAt);
        $order->method('getCustomer')->willReturn($customer);
        $order->method('getShippingAddress')->willReturn($address);
        $order->method('getItems')->willReturn(new ArrayCollection([$item]));
        $order->method('getItemsTotal')->willReturn(600);
        $order->method('getNotes')->willReturn(null);

        $payload = $this->normalizer->normalize($order);

        $this->assertSame('751', $payload['remote_id']);
        $this->assertSame('QF12345678', $payload['display_id']);
        $this->assertSame('deliver_by_partner', $payload['fulfillment_type']);
        $this->assertSame('delivery', $payload['mode']);
        $this->assertSame('web', $payload['source']);
        $this->assertSame($shippedAt->format(\DateTime::ATOM), $payload['due_date']);
        $this->assertSame(600, $payload['total']);
        $this->assertArrayNotHasKey('comment', $payload);

        $this->assertSame([
            'remote_id' => '42',
            'fname'     => 'Jean',
            'name'      => 'Dupont',
            'mail'      => 'jean@example.com',
            'phone'     => '+33612345678',
        ], $payload['customer']);

        $this->assertSame([
            'name'     => 'Chez Jean',
            'street'   => '12 rue de la Paix',
            'zip_code' => '75001',
            'city'     => 'Paris',
        ], $payload['address']);

        $this->assertCount(1, $payload['items']);
        $this->assertSame([
            'id'        => 1269330,
            'remote_id' => 'ZD1269330_variant',
            'type'      => 'dish',
            'price'     => 600,
        ], $payload['items'][0]);
    }

    public function testItemWithQuantityIsRepeated(): void
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1983', 'zelty_internal_id' => '1983']);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1983_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(new ArrayCollection());

        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(1200);
        $item->method('getQuantity')->willReturn(3);

        $order = $this->buildMinimalOrder([$item], 3600);

        $payload = $this->normalizer->normalize($order);

        $this->assertCount(3, $payload['items']);
        foreach ($payload['items'] as $entry) {
            $this->assertSame(1983, $entry['id']);
            $this->assertSame(1200, $entry['price']);
        }
    }

    public function testDishItemWithModifiers(): void
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1976713', 'zelty_internal_id' => '1976713']);

        $option = new ProductOption();
        $option->setCode('ZO276829_46');

        $optionValueWithZelty = new ProductOptionValue();
        $optionValueWithZelty->setMetadata(['zelty_id' => 'ZOV1403530', 'zelty_internal_id' => '1403530']);
        $optionValueWithZelty->setPrice(200);
        $optionValueWithZelty->setOption($option);

        $optionValueWithoutZelty = new ProductOptionValue();

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1976713_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(
            new ArrayCollection([$optionValueWithZelty, $optionValueWithoutZelty])
        );

        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(1480);
        $item->method('getQuantity')->willReturn(1);

        $order = $this->buildMinimalOrder([$item], 1480);

        $payload = $this->normalizer->normalize($order);

        $this->assertCount(1, $payload['items']);
        $this->assertSame(1976713, $payload['items'][0]['id']);
        $this->assertSame('dish', $payload['items'][0]['type']);
        $this->assertSame([
            [
                'option_id'       => 276829,
                'option_value_id' => 1403530,
                'quantity'        => 1,
                'price'           => 200,
            ],
        ], $payload['items'][0]['modifiers']);
    }

    public function testMenuItemWithDishes(): void
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZM87499', 'zelty_internal_id' => '87499']);

        $menuPartOption1 = new ProductOption();
        $menuPartOption1->setCode('ZMP141228');

        $menuPartOption2 = new ProductOption();
        $menuPartOption2->setCode('ZMP141229');

        $dishValue1 = new ProductOptionValue();
        $dishValue1->setMetadata(['zelty_id' => 'ZD1976713', 'zelty_internal_id' => '1976713']);
        $dishValue1->setOption($menuPartOption1);

        $dishValue2 = new ProductOptionValue();
        $dishValue2->setMetadata(['zelty_id' => 'ZD907281', 'zelty_internal_id' => '907281']);
        $dishValue2->setOption($menuPartOption2);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZM87499_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(
            new ArrayCollection([$dishValue1, $dishValue2])
        );

        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(1670);
        $item->method('getQuantity')->willReturn(1);

        $order = $this->buildMinimalOrder([$item], 1670);

        $payload = $this->normalizer->normalize($order);

        $this->assertCount(1, $payload['items']);
        $this->assertSame(87499, $payload['items'][0]['id']);
        $this->assertSame('menu', $payload['items'][0]['type']);
        $this->assertSame([
            ['id_part' => 141228, 'id' => 1976713],
            ['id_part' => 141229, 'id' => 907281],
        ], $payload['items'][0]['dishes']);
        $this->assertArrayNotHasKey('modifiers', $payload['items'][0]);
    }

    public function testNotesAreTruncatedTo256Characters(): void
    {
        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn(null);
        $item->method('getUnitPrice')->willReturn(0);
        $item->method('getQuantity')->willReturn(1);

        $order = $this->buildMinimalOrder([$item], 0, str_repeat('a', 300));

        $payload = $this->normalizer->normalize($order);

        $this->assertSame(256, strlen($payload['comment']));
    }

    /**
     * A customer who signed up through the web never has firstName/lastName
     * captured (the web registration form only collects email/username/
     * password, unlike the app's own signup flow) — Zelty rejects the whole
     * order push unless one of customer.fname/name/company is non-empty, so
     * this falls back to the email's local part instead of failing outright.
     */
    public function testCustomerWithNoNameFallsBackToEmailLocalPart(): void
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getId')->willReturn(42);
        $customer->method('getFirstName')->willReturn(null);
        $customer->method('getLastName')->willReturn(null);
        $customer->method('getEmail')->willReturn('john.doe@example.com');
        $customer->method('getTelephone')->willReturn('+33612345678');

        $order = $this->buildMinimalOrder([], 0, customer: $customer);

        $payload = $this->normalizer->normalize($order);

        $this->assertSame('john.doe', $payload['customer']['fname']);
        $this->assertNull($payload['customer']['name']);
    }

    public function testCustomerWithBlankStringNameAlsoFallsBack(): void
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getId')->willReturn(42);
        $customer->method('getFirstName')->willReturn('');
        $customer->method('getLastName')->willReturn('');
        $customer->method('getEmail')->willReturn('a@b.com');
        $customer->method('getTelephone')->willReturn(null);

        $order = $this->buildMinimalOrder([], 0, customer: $customer);

        $payload = $this->normalizer->normalize($order);

        $this->assertSame('a', $payload['customer']['fname']);
    }

    public function testCustomerWithNoNameAndNoEmailFallsBackToAGenericName(): void
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getId')->willReturn(42);
        $customer->method('getFirstName')->willReturn(null);
        $customer->method('getLastName')->willReturn(null);
        $customer->method('getEmail')->willReturn(null);
        $customer->method('getTelephone')->willReturn('+33612345678');

        $order = $this->buildMinimalOrder([], 0, customer: $customer);

        $payload = $this->normalizer->normalize($order);

        $this->assertSame('Client', $payload['customer']['fname']);
    }

    public function testSupportsNormalization(): void
    {
        $order = $this->createMock(OrderInterface::class);
        $this->assertTrue($this->normalizer->supportsNormalization($order));
        $this->assertFalse($this->normalizer->supportsNormalization(new \stdClass()));
    }

    /**
     * Paid options live in "menu_item_modifier" adjustments, not in the unit price.
     * Zelty totals an order from the item prices alone — it ignores
     * modifiers[].price — so leaving them out made it reject the whole push with
     * "Does not match calculated total".
     */
    public function testPaidOptionIsFoldedIntoTheItemPrice(): void
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1198738', 'zelty_internal_id' => '1198738']);

        $option = new ProductOption();
        $option->setCode('ZO267562_46');

        $optionValue = new ProductOptionValue();
        $optionValue->setMetadata(['zelty_id' => 'ZOV1356199', 'zelty_internal_id' => '1356199']);
        $optionValue->setPrice(100);
        $optionValue->setOption($option);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1198738_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(new ArrayCollection([$optionValue]));

        // "Box de poulet croustillant Panko" at 8,90 € + 1,00 € of marinade
        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(890);
        $item->method('getQuantity')->willReturn(1);
        $item->method('getAdjustmentsTotal')
            ->with(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT)
            ->willReturn(100);

        $order = $this->buildMinimalOrder([$item], 990);

        $payload = $this->normalizer->normalize($order);

        $this->assertSame(990, $payload['items'][0]['price']);
        $this->assertSame(990, $payload['total']);
        // Still reported, even though Zelty does not total them
        $this->assertSame(100, $payload['items'][0]['modifiers'][0]['price']);
    }

    public function testPaidOptionIsFoldedIntoEachUnitOfTheLine(): void
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1946813', 'zelty_internal_id' => '1946813']);

        $option = new ProductOption();
        $option->setCode('ZO22956_46');

        $optionValue = new ProductOptionValue();
        $optionValue->setMetadata(['zelty_id' => 'ZOV135603', 'zelty_internal_id' => '135603']);
        $optionValue->setPrice(50);
        $optionValue->setOption($option);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1946813_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(new ArrayCollection([$optionValue]));

        // 3 × (11,90 € + 0,50 €): the adjustment is booked for the whole line
        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(1190);
        $item->method('getQuantity')->willReturn(3);
        $item->method('getAdjustmentsTotal')
            ->with(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT)
            ->willReturn(150);

        $order = $this->buildMinimalOrder([$item], 3720);

        $payload = $this->normalizer->normalize($order);

        $this->assertCount(3, $payload['items']);
        foreach ($payload['items'] as $entry) {
            $this->assertSame(1240, $entry['price']);
        }
        $this->assertSame(3720, array_sum(array_column($payload['items'], 'price')));
    }

    public function testAnInconsistentPayloadIsLogged(): void
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1983', 'zelty_internal_id' => '1983']);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1983_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(new ArrayCollection());

        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn(1000);
        $item->method('getQuantity')->willReturn(1);

        // The order total says 1200, the single item says 1000
        $order = $this->buildMinimalOrder([$item], 1200);

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with(
                $this->stringContains('inconsistent'),
                $this->callback(fn(array $context) => $context['difference'] === 200)
            );

        (new ZeltyOrderNormalizer($this->timelineCalculator, $logger))->normalize($order);
    }

    /**
     * due_date left out means "as soon as possible" to Zelty, so an order
     * whose timeline isn't readable must not silently become an immediate
     * one. The push runs in a worker that re-loads the order from the
     * database, while the timeline is written by the web request that created
     * the order — the worker can get there first, so the expected pickup time
     * is recomputed from the shipping time range instead.
     */
    public function testDueDateIsRecomputedWhenTheTimelineIsNotReadableYet(): void
    {
        $order = $this->buildMinimalOrder([$this->buildPlainItem()], 1000);
        $order->method('getShippingTimeRange')->willReturn(
            TsRange::create(
                new \DateTime('2026-07-01T12:00:00+02:00'),
                new \DateTime('2026-07-01T12:10:00+02:00')
            )
        );

        $timeline = new OrderTimeline();
        $timeline->setPickupExpectedAt(new \DateTime('2026-07-01T11:45:00+02:00'));

        $this->timelineCalculator
            ->expects($this->once())
            ->method('calculate')
            ->with($order)
            ->willReturn($timeline);

        $payload = $this->normalizer->normalize($order);

        $this->assertSame('2026-07-01T11:45:00+02:00', $payload['due_date']);
    }

    public function testDueDateComesFromTheOrderWhenItsTimelineIsThere(): void
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(1);
        $order->method('getNumber')->willReturn('ABC123');
        $order->method('getPickupExpectedAt')->willReturn(new \DateTime('2026-07-01T11:45:00+02:00'));
        $order->method('getItems')->willReturn(new ArrayCollection([$this->buildPlainItem()]));
        $order->method('getItemsTotal')->willReturn(1000);

        $this->timelineCalculator->expects($this->never())->method('calculate');

        $payload = $this->normalizer->normalize($order);

        $this->assertSame('2026-07-01T11:45:00+02:00', $payload['due_date']);
    }

    /**
     * An order with no shipping time range either — nothing left to compute
     * the pickup time from. Zelty gets no due_date, and the reason is logged
     * rather than passing silently for an immediate order.
     */
    public function testAnOrderWithNothingToComputeTheDueDateFromIsLogged(): void
    {
        $order = $this->buildMinimalOrder([$this->buildPlainItem()], 1000);
        $order->method('getShippingTimeRange')->willReturn(null);

        $this->timelineCalculator->expects($this->never())->method('calculate');

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('no expected pickup time'), ['order_id' => 1]);

        $payload = (new ZeltyOrderNormalizer($this->timelineCalculator, $logger))->normalize($order);

        $this->assertNull($payload['due_date']);
    }

    public function testDeliveryFeeIsSentAsItsOwnDishLine(): void
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyDeliveryFeeDishId(2190541);

        $order = $this->buildMinimalOrder([$this->buildPlainItem(1000)], 1000);
        $order->method('getRestaurant')->willReturn($restaurant);
        $order->method('getAdjustmentsTotal')
            ->with(AdjustmentInterface::DELIVERY_ADJUSTMENT)
            ->willReturn(600);

        $payload = $this->normalizer->normalize($order);

        $this->assertCount(2, $payload['items']);
        $this->assertSame(
            ['id' => 2190541, 'type' => 'dish', 'price' => 600],
            $payload['items'][1]
        );
        $this->assertSame(1600, $payload['total']);
    }

    /**
     * Without a fee dish the line cannot be sent, but the fee still counts
     * towards the declared total — a payload Zelty is certain to refuse, and
     * which it refuses silently, in a worker. Refuse to build it instead.
     */
    public function testAFeeWithNoDishConfiguredIsRefusedRatherThanSentSilently(): void
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyDeliveryFeeDishId(null);

        $order = $this->buildMinimalOrder([$this->buildPlainItem(1000)], 1000);
        $order->method('getRestaurant')->willReturn($restaurant);
        $order->method('getAdjustmentsTotal')
            ->with(AdjustmentInterface::DELIVERY_ADJUSTMENT)
            ->willReturn(600);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('no delivery fee dish configured');

        $this->normalizer->normalize($order);
    }

    private function buildPlainItem(int $unitPrice = 1000): OrderItem&\PHPUnit\Framework\MockObject\MockObject
    {
        $product = new Product();
        $product->setMetadata(['zelty_id' => 'ZD1', 'zelty_internal_id' => '1']);

        $variant = $this->createMock(ProductVariant::class);
        $variant->method('getCode')->willReturn('ZD1_variant');
        $variant->method('getProduct')->willReturn($product);
        $variant->method('getOptionValues')->willReturn(new ArrayCollection());

        $item = $this->createMock(OrderItem::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getUnitPrice')->willReturn($unitPrice);
        $item->method('getQuantity')->willReturn(1);

        return $item;
    }

    private function buildMinimalOrder(array $items, int $total, ?string $notes = null, ?Customer $customer = null): OrderInterface&\PHPUnit\Framework\MockObject\MockObject
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(1);
        $order->method('getNumber')->willReturn('ABC123');
        $order->method('getPickupExpectedAt')->willReturn(null);
        $order->method('getCustomer')->willReturn($customer);
        $order->method('getShippingAddress')->willReturn(null);
        $order->method('getItems')->willReturn(new ArrayCollection($items));
        $order->method('getItemsTotal')->willReturn($total);
        $order->method('getNotes')->willReturn($notes);

        return $order;
    }
}
