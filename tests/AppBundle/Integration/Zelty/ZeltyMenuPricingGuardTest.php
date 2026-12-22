<?php

namespace Tests\AppBundle\Integration\Zelty;

use AppBundle\Integration\Zelty\Dto\ZeltyCatalog;
use AppBundle\Integration\Zelty\Dto\ZeltyItem;
use AppBundle\Integration\Zelty\Dto\ZeltyMenuPart;
use AppBundle\Integration\Zelty\Dto\ZeltyPrice;
use AppBundle\Integration\Zelty\ZeltyCatalogMisconfiguredException;
use AppBundle\Integration\Zelty\ZeltyMenuPricingGuard;
use PHPUnit\Framework\TestCase;

/**
 * Both shapes here are taken from live catalogs: Bioburger's "Coopcycle",
 * which is configured, and Made Burger's "Naofood", which is not and would
 * charge every menu twice.
 */
class ZeltyMenuPricingGuardTest extends TestCase
{
    /**
     * Bioburger: the mandatory main choice is 0 because the menu covers it,
     * and the optional extras carry real supplements.
     */
    public function testAConfiguredCatalogPasses(): void
    {
        $catalog = $this->catalog(
            menuPrice: 990,
            parts: [
                $this->part('ZMP_WRAP', 'WRAP - Chicken Wrap', ['ZD1'], min: 1, max: 1),
                $this->part('ZMP_PLUS', 'Un petit plus ?', ['ZD2'], min: 0, max: 1),
            ],
            dishes: [
                $this->dish('ZD1', 'SIMPLE WRAP CHICKEN', 850, ['ZMP_WRAP' => 0]),
                $this->dish('ZD2', 'LITTLE CHEESEBURGER', 690, ['ZMP_PLUS' => 740]),
            ]
        );

        $this->expectNotToPerformAssertions();
        (new ZeltyMenuPricingGuard())->assertSupplementsAreConfigured($catalog);
    }

    /**
     * Made Burger: "Le New Yorkais" is 2090 and the one burger you must pick
     * adds another 2090.
     */
    public function testACatalogThatWouldChargeTheMenuTwiceIsRefused(): void
    {
        $catalog = $this->catalog(
            menuPrice: 2090,
            parts: [$this->part('ZMP_BURGER', 'Sélectionnez ce burger', ['ZD1'], min: 1, max: 1)],
            dishes: [$this->dish('ZD1', 'New Yorkais', 1690, ['ZMP_BURGER' => 2090])]
        );

        $this->expectException(ZeltyCatalogMisconfiguredException::class);
        $this->expectExceptionMessageMatches('/charge customers twice/');
        $this->expectExceptionMessageMatches('/New Yorkais/');

        (new ZeltyMenuPricingGuard())->assertSupplementsAreConfigured($catalog);
    }

    /**
     * An extra you can decline is a different matter: a restaurant may well
     * sell a 990 addition alongside a 990 menu, and nobody is charged for it
     * unless they ask.
     */
    public function testAnOptionalExtraMayCostAsMuchAsTheMenu(): void
    {
        $catalog = $this->catalog(
            menuPrice: 990,
            parts: [$this->part('ZMP_PLUS', 'Un petit plus ?', ['ZD1'], min: 0, max: 1)],
            dishes: [$this->dish('ZD1', 'SECOND BURGER', 990, ['ZMP_PLUS' => 990])]
        );

        $this->expectNotToPerformAssertions();
        (new ZeltyMenuPricingGuard())->assertSupplementsAreConfigured($catalog);
    }

    /**
     * Equal prices are only a contradiction when the menu has a price to
     * double in the first place.
     */
    public function testAFreeMenuIsNotFlagged(): void
    {
        $catalog = $this->catalog(
            menuPrice: 0,
            parts: [$this->part('ZMP_BURGER', 'Pick one', ['ZD1'], min: 1, max: 1)],
            dishes: [$this->dish('ZD1', 'Burger', 1690, ['ZMP_BURGER' => 0])]
        );

        $this->expectNotToPerformAssertions();
        (new ZeltyMenuPricingGuard())->assertSupplementsAreConfigured($catalog);
    }

    public function testTheMessageNamesTheCatalogAndCountsEveryOffender(): void
    {
        $catalog = $this->catalog(
            menuPrice: 2090,
            parts: [$this->part('ZMP_BURGER', 'Sélectionnez ce burger', ['ZD1', 'ZD2'], min: 1, max: 1)],
            dishes: [
                $this->dish('ZD1', 'New Yorkais', 1690, ['ZMP_BURGER' => 2090]),
                $this->dish('ZD2', 'Blue cheese', 1590, ['ZMP_BURGER' => 2090]),
            ]
        );

        try {
            (new ZeltyMenuPricingGuard())->assertSupplementsAreConfigured($catalog);
            $this->fail('expected the catalog to be refused');
        } catch (ZeltyCatalogMisconfiguredException $e) {
            $this->assertStringContainsString('Naofood', $e->getMessage());
            $this->assertStringContainsString('2 menu choice(s)', $e->getMessage());
        }
    }

    private function catalog(int $menuPrice, array $parts, array $dishes): ZeltyCatalog
    {
        $menu = new ZeltyItem(
            id: 'ZM1',
            type: ZeltyItem::TYPE_MENU,
            name: 'Le New Yorkais',
            price: new ZeltyPrice(price: $menuPrice),
            parts: array_map(fn (ZeltyMenuPart $p): string => $p->id, $parts),
        );

        return new ZeltyCatalog(
            id: 'ea6bafad',
            name: 'Naofood',
            items: array_merge([$menu], $dishes),
            menuParts: $parts,
        );
    }

    private function part(string $id, string $name, array $dishIds, int $min, int $max): ZeltyMenuPart
    {
        return new ZeltyMenuPart(id: $id, name: $name, dishIds: $dishIds, minChoices: $min, maxChoices: $max);
    }

    /** @param array<string, int> $overrides part id => price in that part */
    private function dish(string $id, string $name, int $base, array $overrides): ZeltyItem
    {
        return new ZeltyItem(
            id: $id,
            type: ZeltyItem::TYPE_DISH,
            name: $name,
            price: new ZeltyPrice(
                price: $base,
                overrides: array_map(
                    fn (string $partId, int $price): array => [
                        'context' => ['type' => 'menu_part', 'value' => $partId],
                        'price'   => $price,
                    ],
                    array_keys($overrides),
                    array_values($overrides)
                )
            ),
        );
    }
}
