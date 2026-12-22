<?php

namespace Tests\AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductOption;
use AppBundle\Entity\Sylius\ProductOptionValue;
use AppBundle\Entity\Sylius\ProductVariant;
use AppBundle\Integration\Zelty\Dto\ZeltyItem;
use AppBundle\Integration\Zelty\Dto\ZeltyMenuPart;
use AppBundle\Integration\Zelty\Dto\ZeltyPrice;
use AppBundle\Integration\Zelty\ZeltyImageMapper;
use AppBundle\Integration\Zelty\ZeltyMenuMapper;
use AppBundle\Sylius\Product\ProductOptionInterface;
use Cocur\Slugify\SlugifyInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\FilterCollection;
use Doctrine\Persistence\ObjectRepository;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;

/**
 * A Zelty menu part carries its own minimum_choices/maximum_choices, a
 * supplement, and a list of dishes that each have their own enabled state.
 * None of that used to survive the import: the part DTO dropped the range,
 * the option was left on ProductOption's defaults, and an option value's
 * enabled flag was taken from the *menu* once, at creation.
 *
 * Reported by the Bioburger shop on the "sicklo" instance: optional parts
 * ("Un accompagnement ?", "Nos boissons" — both minimum_choices 0) were
 * forced on the customer, and dishes disabled in Zelty stayed selectable.
 */
class ZeltyMenuPartOptionsTest extends TestCase
{
    public function testOptionalPartIsNotForcedOnTheCustomer(): void
    {
        // "Un accompagnement ?" as Zelty sends it: pick at most one, or none.
        $option = $this->importPartAndGetOption(
            new ZeltyMenuPart(id: 'ZMP19472', name: 'Un accompagnement ?', dishIds: ['ZD1'], minChoices: 0, maxChoices: 1)
        );

        // The plain radio path is hardcoded to require one selection whatever
        // valuesRange says, so an optional part has to go through "additional".
        $this->assertTrue($option->isAdditional());
        $this->assertSame(0, $option->getValuesRange()->getLower());
        $this->assertSame(1, $option->getValuesRange()->getUpper());
    }

    public function testMandatorySinglePickStaysOnTheRadioPath(): void
    {
        $option = $this->importPartAndGetOption(
            new ZeltyMenuPart(id: 'ZMP118593', name: 'WRAP - Chicken Wrap', dishIds: ['ZD1'], minChoices: 1, maxChoices: 1)
        );

        $this->assertFalse($option->isAdditional());
        $this->assertSame(1, $option->getValuesRange()->getLower());
    }

    public function testMultiPickPartIsAdditional(): void
    {
        $option = $this->importPartAndGetOption(
            new ZeltyMenuPart(id: 'ZMP_SAUCES', name: 'Sauces', dishIds: ['ZD1'], minChoices: 0, maxChoices: 3)
        );

        $this->assertTrue($option->isAdditional());
        $this->assertSame(3, $option->getValuesRange()->getUpper());
    }

    /**
     * A part Zelty sends without a range at all keeps the importer's historical
     * assumption — a mandatory single pick — rather than silently going optional.
     */
    public function testPartWithoutARangeDefaultsToAMandatorySinglePick(): void
    {
        $option = $this->importPartAndGetOption(
            new ZeltyMenuPart(id: 'ZMP_NO_RANGE', name: 'Part', dishIds: ['ZD1'])
        );

        $this->assertFalse($option->isAdditional());
        $this->assertSame(1, $option->getValuesRange()->getLower());
        $this->assertSame(1, $option->getValuesRange()->getUpper());
    }

    public function testDisabledDishIsNotSelectableInsideAMenu(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_DRINK', name: 'Nos boissons', dishIds: ['ZD_OK', 'ZD_OFF'], minChoices: 0, maxChoices: 1);

        $option = $this->importPartAndGetOption($part, [
            'ZD_OK'  => $this->dishProduct(true),
            'ZD_OFF' => $this->dishProduct(false),
        ]);

        $this->assertTrue($this->valueByCode($option, 'ZMP_DRINK_ZD_OK')->isEnabled());
        $this->assertFalse($this->valueByCode($option, 'ZMP_DRINK_ZD_OFF')->isEnabled());
    }

    public function testDisabledPartHidesAllItsChoices(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_OFF', name: 'Part', dishIds: ['ZD_OK'], disabled: true);

        $option = $this->importPartAndGetOption($part, ['ZD_OK' => $this->dishProduct(true)]);

        $this->assertFalse($this->valueByCode($option, 'ZMP_OFF_ZD_OK')->isEnabled());
    }

    /**
     * The state used to be written only when the value was first created, so a
     * dish disabled in Zelty after the first import stayed selectable forever.
     */
    public function testAnExistingChoiceIsRefreshedOnReimport(): void
    {
        $stale = new ProductOptionValue();
        $stale->setFallbackLocale('fr');
        $stale->setCurrentLocale('fr');
        $stale->setCode('ZMP_DRINK_ZD_OFF');
        $stale->setValue('Coca');
        $stale->setEnabled(true);
        $stale->setPrice(0);

        $part = new ZeltyMenuPart(id: 'ZMP_DRINK', name: 'Nos boissons', dishIds: ['ZD_OFF'], minChoices: 0, maxChoices: 1);

        $option = $this->importPartAndGetOption(
            $part,
            ['ZD_OFF' => $this->dishProduct(false)],
            ['ZMP_DRINK_ZD_OFF' => $stale]
        );

        $this->assertSame($stale, $this->valueByCode($option, 'ZMP_DRINK_ZD_OFF'));
        $this->assertFalse($stale->isEnabled());
    }

    /**
     * The part's own price is only a fallback now — Zelty prices a choice on
     * the dish — but a part that does carry one must still be honoured.
     */
    public function testPartPriceIsUsedWhenTheDishCarriesNoOverride(): void
    {
        $part = new ZeltyMenuPart(
            id: 'ZMP_UPGRADE',
            name: 'Upgrade',
            dishIds: ['ZD1'],
            minChoices: 0,
            maxChoices: 1,
            price: new ZeltyPrice(price: 150)
        );

        $option = $this->importPartAndGetOption($part, ['ZD1' => $this->dishProduct(true)]);

        $this->assertSame(150, $this->valueByCode($option, 'ZMP_UPGRADE_ZD1')->getPrice());
        $this->assertSame(ProductOptionInterface::STRATEGY_OPTION_VALUE, $option->getStrategy());
    }

    public function testAPartAndDishWithNoPricingAtAllLeaveTheChoiceFree(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_FREE', name: 'Part', dishIds: ['ZD1'], price: new ZeltyPrice(price: 0));

        $option = $this->importPartAndGetOption($part, ['ZD1' => $this->dishProduct(true)]);

        $this->assertSame(0, $this->valueByCode($option, 'ZMP_FREE_ZD1')->getPrice());
        $this->assertSame(ProductOptionInterface::STRATEGY_FREE, $option->getStrategy());
    }

    /**
     * Zelty prices a choice on the dish, not on the part: an entry in the
     * dish's own price.overrides keyed by that menu part. menuParts[].price
     * is 0 throughout the live catalog because it is not where a supplement
     * lives, so reading it made every choice inside every menu free.
     */
    public function testAChoiceIsPricedFromTheDishOverrideForThatPart(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_DRINKS', name: 'Nos boissons', dishIds: ['ZD1']);

        $option = $this->importPartAndGetOption(
            $part,
            ['ZD1' => $this->dishProduct(true)],
            [],
            ['ZD1' => $this->dishItem('ZD1', base: 390, overrides: [['menu_part', 'ZMP_DRINKS', 450]])]
        );

        $this->assertSame(450, $this->valueByCode($option, 'ZMP_DRINKS_ZD1')->getPrice());
        $this->assertSame(ProductOptionInterface::STRATEGY_OPTION_VALUE, $option->getStrategy());
    }

    /**
     * An override replaces the base price, it is not added to it — so a dish
     * the menu price already covers comes through free, not at its a la carte
     * price.
     */
    public function testAZeroOverrideKeepsTheChoiceFree(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_WRAP', name: 'WRAP', dishIds: ['ZD1']);

        $option = $this->importPartAndGetOption(
            $part,
            ['ZD1' => $this->dishProduct(true)],
            [],
            ['ZD1' => $this->dishItem('ZD1', base: 850, overrides: [['menu_part', 'ZMP_WRAP', 0]])]
        );

        $this->assertSame(0, $this->valueByCode($option, 'ZMP_WRAP_ZD1')->getPrice());
        $this->assertSame(ProductOptionInterface::STRATEGY_FREE, $option->getStrategy());
    }

    /**
     * Inside a menu a dish can cost less than on its own, not only more.
     */
    public function testAnOverrideBelowTheBasePriceIsHonoured(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_DRINKS', name: 'Nos boissons', dishIds: ['ZD1']);

        $option = $this->importPartAndGetOption(
            $part,
            ['ZD1' => $this->dishProduct(true)],
            [],
            ['ZD1' => $this->dishItem('ZD1', base: 650, overrides: [['menu_part', 'ZMP_DRINKS', 550]])]
        );

        $this->assertSame(550, $this->valueByCode($option, 'ZMP_DRINKS_ZD1')->getPrice());
    }

    /**
     * A dish sits in several parts and carries one override per part, plus
     * mode and tag contexts that mean nothing here.
     */
    public function testOnlyTheOverrideForThisPartIsUsed(): void
    {
        $part = new ZeltyMenuPart(id: 'ZMP_DRINKS', name: 'Nos boissons', dishIds: ['ZD1']);

        $option = $this->importPartAndGetOption(
            $part,
            ['ZD1' => $this->dishProduct(true)],
            [],
            ['ZD1' => $this->dishItem('ZD1', base: 390, overrides: [
                ['menu_part', 'ZMP_KIDS', 0],
                ['mode', '2', 360],
                ['tag', 'ZT1', 410],
                ['menu_part', 'ZMP_DRINKS', 450],
            ])]
        );

        $this->assertSame(450, $this->valueByCode($option, 'ZMP_DRINKS_ZD1')->getPrice());
    }

    private function dishItem(string $id, int $base, array $overrides = []): ZeltyItem
    {
        return new ZeltyItem(
            id: $id,
            type: ZeltyItem::TYPE_DISH,
            name: $id,
            price: new ZeltyPrice(
                price: $base,
                overrides: array_map(
                    fn (array $o): array => ['context' => ['type' => $o[0], 'value' => $o[1]], 'price' => $o[2]],
                    $overrides
                )
            ),
        );
    }

    /**
     * Run one menu through the mapper and hand back the option its single part
     * produced.
     *
     * @param array<string, Product> $productsMap
     * @param array<string, ProductOptionValue> $existingValues rows the repository already holds
     */
    private function importPartAndGetOption(
        ZeltyMenuPart $part,
        array $productsMap = [],
        array $existingValues = [],
        array $dishItems = []
    ): ProductOption {
        if ([] === $productsMap) {
            $productsMap = array_fill_keys($part->dishIds, $this->dishProduct(true));
        }

        $menu = new ZeltyItem(
            id: 'ZM1',
            type: ZeltyItem::TYPE_MENU,
            name: 'Menu',
            price: new ZeltyPrice(price: 990),
            parts: [$part->id],
        );

        $menuMap = $this->buildMapper($existingValues)->importMenus(
            [$menu],
            [$part->id => $part],
            $productsMap,
            [],
            new LocalBusiness(),
            'fr',
            [],
            null,
            [],
            $dishItems
        );

        foreach ($menuMap['ZM1']->getOptions() as $option) {
            if ($option->getCode() === $part->id) {
                return $option;
            }
        }

        $this->fail(sprintf('No option was created for menu part "%s"', $part->id));
    }

    private function valueByCode(ProductOption $option, string $code): ProductOptionValue
    {
        foreach ($option->getValues() as $value) {
            if ($value->getCode() === $code) {
                return $value;
            }
        }

        $this->fail(sprintf('Option "%s" has no value "%s"', $option->getCode(), $code));
    }

    private function dishProduct(bool $enabled): Product
    {
        $product = new Product();
        $product->setFallbackLocale('fr');
        $product->setCurrentLocale('fr');
        $product->setEnabled($enabled);
        $product->addVariant(new ProductVariant());

        return $product;
    }

    /**
     * @param array<string, ProductOptionValue> $existingValues
     */
    private function buildMapper(array $existingValues = []): ZeltyMenuMapper
    {
        $repository = $this->createMock(ObjectRepository::class);
        $repository->method('findOneBy')->willReturnCallback(
            fn (array $criteria) => $existingValues[$criteria['code'] ?? ''] ?? null
        );

        $filters = $this->createMock(FilterCollection::class);
        $filters->method('isEnabled')->willReturn(false);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('getFilters')->willReturn($filters);

        $productFactory = $this->createMock(ProductFactoryInterface::class);
        $productFactory->method('createNew')->willReturnCallback(function () {
            $product = new Product();
            $product->setFallbackLocale('fr');
            $product->setCurrentLocale('fr');

            return $product;
        });

        $variantFactory = $this->createMock(ProductVariantFactoryInterface::class);
        $variantFactory->method('createForProduct')->willReturnCallback(function () {
            $variant = new ProductVariant();
            $variant->setFallbackLocale('fr');
            $variant->setCurrentLocale('fr');

            return $variant;
        });

        $slugify = $this->createMock(SlugifyInterface::class);
        $slugify->method('slugify')->willReturn('menu-slug');

        return new ZeltyMenuMapper(
            $productFactory,
            $variantFactory,
            $em,
            $slugify,
            $this->createMock(ZeltyImageMapper::class)
        );
    }
}
