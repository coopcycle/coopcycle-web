<?php

namespace Tests\AppBundle\Sylius\OrderProcessing;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Restaurant;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Sylius\OrderItem;
use AppBundle\Service\NullLoggingUtils;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\OrderProcessing\OrderOptionsProcessor;
use AppBundle\Sylius\Product\ProductOptionInterface;
use AppBundle\Sylius\Product\ProductOptionValueInterface;
use AppBundle\Sylius\Product\ProductVariantInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class OrderOptionsProcessorTest extends KernelTestCase
{
    use ProphecyTrait;

    private $adjustmentFactory;
    private $orderOptionsProcessor;
    private $orderItemQuantityModifier;

    public function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->adjustmentFactory = static::getContainer()->get('sylius.factory.adjustment');
        $this->orderItemQuantityModifier = static::getContainer()->get('sylius.modifier.order_item_quantity');
        $this->orderOptionsProcessor = new OrderOptionsProcessor(
            $this->adjustmentFactory,
            new NullLogger(),
            new NullLoggingUtils()
        );
    }

    private function createProductOption($strategy)
    {
        $option = $this->prophesize(ProductOptionInterface::class);
        $option
            ->getStrategy()
            ->willReturn($strategy);

        return $option->reveal();
    }

    private function createProductOptionValue(ProductOptionInterface $option, $value, $price = null)
    {
        $optionValue = $this->prophesize(ProductOptionValueInterface::class);
        $optionValue
            ->getOption()
            ->willReturn($option);
        $optionValue
            ->getValue()
            ->willReturn($value);
        $optionValue
            ->getPrice()
            ->willReturn($price);

        return $optionValue->reveal();
    }

    private function createProductVariant(array $optionValues = [], ?int $weight = null)
    {
        $productVariant = $this->prophesize(ProductVariantInterface::class);
        $productVariant
            ->getWeight()
            ->willReturn($weight);
        $productVariant
            ->getOptionValues()
            ->willReturn(new ArrayCollection($optionValues));
        $productVariant
            ->getQuantityForOptionValue(Argument::type(ProductOptionValueInterface::class))
            ->willReturn(1);
        $productVariant
            ->getCode()
            ->willReturn('code');
        
        return $productVariant->reveal();
    }

    private function createOrderItem($total, ProductVariantInterface $variant, $quantity = 1)
    {
        $orderItem = new OrderItem();

        $orderItem->setVariant($variant);

        $this->orderItemQuantityModifier->modify($orderItem, $quantity);

        return $orderItem;
    }

    private function createRestaurant()
    {
        $restaurant = $this->prophesize(Restaurant::class);

        return $restaurant->reveal();
    }

    public function testSnapshotsTheItemWeight()
    {
        $order = new Order();
        $order->addRestaurant($this->createRestaurant());

        $productVariant = $this->createProductVariant([], 4000);
        $orderItem = $this->createOrderItem(100, $productVariant);
        $order->addItem($orderItem);

        $this->orderOptionsProcessor->process($order);

        $this->assertEquals(4000, $orderItem->getWeight());
    }

    public function testDoesNotSnapshotTheItemWeightOnceADeliveryExists()
    {
        $order = new Order();
        $order->addRestaurant($this->createRestaurant());

        // The variant weighs 9000 now, but the weight was already frozen on
        // the delivery's dropoff task when the order was accepted.
        $productVariant = $this->createProductVariant([], 9000);
        $orderItem = $this->createOrderItem(100, $productVariant);
        $orderItem->setWeight(4000);
        $order->addItem($orderItem);
        $order->setDelivery(new Delivery());

        $this->orderOptionsProcessor->process($order);

        $this->assertEquals(4000, $orderItem->getWeight());
    }

    public function testOrderItemWithoutOptions()
    {
        $order = new Order();
        $order->addRestaurant($this->createRestaurant());

        $productVariant = $this->createProductVariant();
        $order->addItem($this->createOrderItem(100, $productVariant));

        $this->orderOptionsProcessor->process($order);

        $adjustments = $order->getAdjustmentsRecursively(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT);

        $this->assertCount(0, $adjustments);
    }

    public function testOrderItemWithOptionStrategyFree()
    {
        $order = new Order();
        $order->addRestaurant($this->createRestaurant());

        $productOption = $this->createProductOption(ProductOptionInterface::STRATEGY_FREE);
        $productOptionValue = $this->createProductOptionValue($productOption, 'Foo');

        $productVariant = $this->createProductVariant([$productOptionValue]);
        $order->addItem($this->createOrderItem(100, $productVariant));

        $this->orderOptionsProcessor->process($order);

        $adjustments = $order->getAdjustmentsRecursively(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT);

        $this->assertCount(1, $adjustments);
        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(0)->getType());
        $this->assertEquals('1 × Foo', $adjustments->get(0)->getLabel());
        $this->assertEquals(0, $adjustments->get(0)->getAmount());
        $this->assertFalse($adjustments->get(0)->isNeutral());
    }

    public function testOrderItemWithOptionStrategyOptionValue()
    {
        $order = new Order();
        $order->addRestaurant($this->createRestaurant());

        $productOption = $this->createProductOption(ProductOptionInterface::STRATEGY_OPTION_VALUE);

        $productOptionValue1 = $this->createProductOptionValue($productOption, 'Foo', 100);
        $productOptionValue2 = $this->createProductOptionValue($productOption, 'Bar', 0);

        $productVariant = $this->createProductVariant([$productOptionValue1, $productOptionValue2]);
        $order->addItem($this->createOrderItem(100, $productVariant));

        $this->orderOptionsProcessor->process($order);

        $adjustments = $order->getAdjustmentsRecursively(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT);

        $this->assertCount(2, $adjustments);

        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(0)->getType());
        $this->assertEquals('1 × Foo', $adjustments->get(0)->getLabel());
        $this->assertEquals(100, $adjustments->get(0)->getAmount());
        $this->assertFalse($adjustments->get(0)->isNeutral());

        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(1)->getType());
        $this->assertEquals('1 × Bar', $adjustments->get(1)->getLabel());
        $this->assertEquals(0, $adjustments->get(1)->getAmount());
        $this->assertFalse($adjustments->get(1)->isNeutral());

        $order->clearItems();

        $order->addItem($this->createOrderItem(100, $productVariant, 2));

        $this->orderOptionsProcessor->process($order);

        $adjustments = $order->getAdjustmentsRecursively(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT);

        $this->assertCount(2, $adjustments);

        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(0)->getType());
        $this->assertEquals('1 × Foo', $adjustments->get(0)->getLabel());
        $this->assertEquals(200, $adjustments->get(0)->getAmount());
        $this->assertFalse($adjustments->get(0)->isNeutral());

        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(1)->getType());
        $this->assertEquals('1 × Bar', $adjustments->get(1)->getLabel());
        $this->assertEquals(0, $adjustments->get(1)->getAmount());
        $this->assertFalse($adjustments->get(1)->isNeutral());
    }

    public function testOrderItemWithOptionStrategyOptionValueWithQuantity()
    {
        $ingredients = $this->createProductOption(
            ProductOptionInterface::STRATEGY_OPTION_VALUE
        );

        $avocado = $this->createProductOptionValue($ingredients, 'Avocado', 100);
        $salad   = $this->createProductOptionValue($ingredients, 'Salad', 100);

        $variant = $this->prophesize(ProductVariantInterface::class);
        $variant
            ->getWeight()
            ->willReturn(null);
        $variant
            ->getOptionValues()
            ->willReturn(new ArrayCollection([ $avocado, $salad ]));
        $variant
            ->getQuantityForOptionValue($avocado)
            ->willReturn(3);
        $variant
            ->getQuantityForOptionValue($salad)
            ->willReturn(2);
        $variant
            ->getCode()
            ->willReturn('code');

        $order = new Order();
        $order->addRestaurant($this->createRestaurant());

        $order->addItem($this->createOrderItem(700, $variant->reveal()));

        $this->orderOptionsProcessor->process($order);

        $adjustments = $order->getAdjustmentsRecursively(
            AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT
        );

        $this->assertCount(2, $adjustments);

        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(0)->getType());
        $this->assertEquals('3 × Avocado', $adjustments->get(0)->getLabel());
        $this->assertEquals(300, $adjustments->get(0)->getAmount());
        $this->assertFalse($adjustments->get(0)->isNeutral());

        $this->assertEquals(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT, $adjustments->get(1)->getType());
        $this->assertEquals('2 × Salad', $adjustments->get(1)->getLabel());
        $this->assertEquals(200, $adjustments->get(1)->getAmount());
        $this->assertFalse($adjustments->get(1)->isNeutral());
    }
}
