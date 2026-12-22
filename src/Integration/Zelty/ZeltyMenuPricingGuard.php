<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Integration\Zelty\Dto\ZeltyCatalog;
use AppBundle\Integration\Zelty\Dto\ZeltyItem;
use AppBundle\Integration\Zelty\Dto\ZeltyMenuPart;
use AppBundle\Integration\Zelty\Dto\ZeltyPrice;

/**
 * Refuses a catalog whose menu supplements have never been configured.
 *
 * A menu is priced as its own price plus the menu_part override of each
 * choice. In a configured catalog the mandatory main choice overrides to 0 —
 * the menu price already covers it — and the extras carry real deltas.
 *
 * Zelty appears to seed those overrides with a copy of the item's own price,
 * and the mandatory part with a copy of the menu price, until someone sets
 * the real supplement. Imported as written, a menu whose mandatory choice
 * repeats the menu price charges it twice: Made Burger's "Naofood" catalog
 * asks 2090 for "Le New Yorkais" and another 2090 for the one burger you
 * must pick, so the menu would ring up at 4180.
 *
 * A mandatory choice costing exactly as much as the whole menu cannot be a
 * supplement under any reading, so this is a contradiction in the data
 * rather than a pricing model we do not understand. Refusing is deliberate:
 * nothing here can repair the rest of such a catalog — the sides in that
 * same menu are at full a la carte price too — and silently importing it
 * overcharges real customers. The restaurant has to configure the catalog,
 * or be pointed at one that already is.
 */
class ZeltyMenuPricingGuard
{
    private const MAX_REPORTED = 5;

    /**
     * @throws ZeltyCatalogMisconfiguredException
     */
    public function assertSupplementsAreConfigured(ZeltyCatalog $catalog): void
    {
        $parts  = $this->indexById($catalog->menuParts);
        $dishes = $this->indexById($catalog->getDishes());

        $problems = [];

        foreach ($catalog->getMenus() as $menu) {
            $menuPrice = $menu->price->price ?? 0;

            if ($menuPrice <= 0) {
                continue;
            }

            foreach ($menu->parts as $partId) {
                $part = $parts[$partId] ?? null;

                if ($part === null || !$this->isMandatorySinglePick($part)) {
                    continue;
                }

                foreach ($part->dishIds as $dishId) {
                    $dish = $dishes[$dishId] ?? null;

                    if ($dish === null) {
                        continue;
                    }

                    $override = $dish->price?->overrideFor(ZeltyPrice::CONTEXT_MENU_PART, $partId);

                    if ($override !== null && $override === $menuPrice) {
                        $problems[] = sprintf(
                            '"%s" costs %d, and picking "%s" in its mandatory part "%s" adds %d more',
                            $menu->name ?? $menu->id,
                            $menuPrice,
                            $dish->name ?? $dish->id,
                            $part->name ?? $part->id,
                            $override
                        );
                    }
                }
            }
        }

        if ($problems === []) {
            return;
        }

        throw new ZeltyCatalogMisconfiguredException(sprintf(
            'Catalog "%s" (%s) has %d menu choice(s) priced at the full menu price, which would charge '
            . 'customers twice. Its menu supplements have most likely never been configured in Zelty. '
            . 'Import refused. Examples: %s',
            $catalog->name ?? '?',
            $catalog->id,
            count($problems),
            implode('; ', array_slice($problems, 0, self::MAX_REPORTED))
        ));
    }

    /**
     * Only a part you cannot decline and cannot pick twice. An optional extra
     * may legitimately cost as much as the menu it is added to.
     */
    private function isMandatorySinglePick(ZeltyMenuPart $part): bool
    {
        return $part->minChoices >= 1 && $part->maxChoices <= 1;
    }

    /**
     * @param ZeltyItem[]|ZeltyMenuPart[] $objects
     * @return array<string, mixed>
     */
    private function indexById(array $objects): array
    {
        $byId = [];

        foreach ($objects as $object) {
            $byId[$object->id] = $object;
        }

        return $byId;
    }
}
