<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductTaxon;
use AppBundle\Entity\Sylius\Taxon;
use AppBundle\Integration\Zelty\Dto\ZeltyItem;
use AppBundle\Integration\Zelty\Dto\ZeltyMenuPart;
use AppBundle\Integration\Zelty\Dto\ZeltyTag;
use Cocur\Slugify\SlugifyInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Taxonomy\Factory\TaxonFactoryInterface;

class ZeltyTaxonMapper
{
    public function __construct(
        private TaxonFactoryInterface $taxonFactory,
        private EntityManagerInterface $em,
        private SlugifyInterface $slugify,
    ) {}

    public function importMenus(
        array $menus,
        Taxon $parentTaxon,
        array $productsMap,
        array $menuPartsMap,
        string $locale,
        LocalBusiness $restaurant
    ): array {
        $taxonMap = [];
        foreach ($menus as $menu) {
            $taxon = $this->importMenuAsTaxon($menu, $parentTaxon, $locale);
            $this->importMenuParts($menu, $taxon, $productsMap, $menuPartsMap, $locale, $restaurant);
            $taxonMap[$taxon->getCode()] = $taxon;
        }
        return $taxonMap;
    }

    public function importTags(
        array $tags,
        Taxon $parentTaxon,
        array $productsMap,
        string $locale
    ): void {
        foreach ($tags as $tag) {
            $taxon = $this->importTagAsTaxon($tag, $parentTaxon, $locale);
            $this->linkProductsToTaxon($taxon, $tag->itemIds, $productsMap);
        }

        $this->removeStaleTagTaxons($parentTaxon, $tags);
    }

    /**
     * A tag still present in the catalog gets its stale product links
     * cleaned up by linkProductsToTaxon() above — but a tag deleted from
     * Zelty entirely is never visited by that loop at all, so nothing ever
     * revisits the taxon importTagAsTaxon() created for it on a previous
     * import. Left alone it lingers forever, and disabling it wouldn't even
     * hide it: unlike Product/ProductOptionValue, Taxon.enabled isn't
     * checked anywhere in the menu display path (Taxon::getMenuChildren()
     * returns getChildren() unfiltered, and DisabledFilter doesn't cover
     * Taxon at all) — only actually removing it from the tree does.
     *
     * The root taxon's children mix tag-derived categories with
     * menu-derived ones (importMenus() parents menu taxons under the same
     * root), so this only touches children whose Zelty id looks like a tag
     * id ("ZT...") — anything else is a sibling menu taxon this loop has no
     * business touching.
     */
    private function removeStaleTagTaxons(Taxon $parentTaxon, array $tags): void
    {
        $currentTagIds = array_map(fn (ZeltyTag $tag) => $tag->id, $tags);

        foreach ($parentTaxon->getChildren() as $child) {
            // getChildren() is typed to the base TaxonInterface; every child
            // is actually our own entity, this just narrows it for PHPStan.
            /** @var Taxon $child */
            $zeltyId = $child->getZeltyId();

            if ($zeltyId === null || !str_starts_with($zeltyId, 'ZT')) {
                continue;
            }

            if (in_array($zeltyId, $currentTagIds, true)) {
                continue;
            }

            $this->removeTaxonAndItsProductLinks($child);
        }
    }

    private function removeTaxonAndItsProductLinks(Taxon $taxon): void
    {
        foreach ($this->em->getRepository(ProductTaxon::class)->findBy(['taxon' => $taxon]) as $productTaxon) {
            $this->em->remove($productTaxon);
        }

        $this->em->remove($taxon);
    }

    private function importMenuAsTaxon(ZeltyItem $menu, Taxon $parentTaxon, string $locale): Taxon
    {
        $taxon = $this->findOrCreateTaxon($menu->id, $locale);
        $this->updateTaxonFromItem($taxon, $menu, $parentTaxon);
        return $taxon;
    }

    private function importTagAsTaxon(ZeltyTag $tag, Taxon $parentTaxon, string $locale): Taxon
    {
        $taxon = $this->findOrCreateTaxon($tag->id, $locale);
        $this->updateTaxonFromTag($taxon, $tag, $parentTaxon);
        return $taxon;
    }

    private function findOrCreateTaxon(string $code, string $locale): Taxon
    {
        $taxon = $this->em->getRepository(Taxon::class)->findOneBy(['code' => $code]);
        if ($taxon !== null) {
            $taxon->setCurrentLocale($locale);
            $taxon->setFallbackLocale($locale);
            return $taxon;
        }

        /** @var Taxon $taxon */
        $taxon = $this->taxonFactory->createNew();
        $taxon->setCode($code);
        $taxon->setCurrentLocale($locale);
        $taxon->setFallbackLocale($locale);
        $this->em->persist($taxon);

        return $taxon;
    }

    private function updateTaxonFromItem(Taxon $taxon, ZeltyItem $item, Taxon $parentTaxon): void
    {
        $taxon->setName($item->name);
        $taxon->setDescription($item->description);
        $taxon->setEnabled(!$item->disabled);
        $taxon->setSlug($this->generateSlug($item->name, $item->id));
        $taxon->setParent($parentTaxon);
        $taxon->setZeltyId($item->id);
        $taxon->setZeltyInternalId($item->internalId);
    }

    private function updateTaxonFromTag(Taxon $taxon, ZeltyTag $tag, Taxon $parentTaxon): void
    {
        $taxon->setName($tag->name);
        $taxon->setDescription($tag->description);
        $taxon->setEnabled(!$tag->disabled);
        $taxon->setSlug($this->generateSlug($tag->name, $tag->id));
        $taxon->setParent($parentTaxon);
        $taxon->setZeltyId($tag->id);
        $taxon->setZeltyInternalId($tag->internalId);
    }

    private function generateSlug(?string $name, string $id): string
    {
        return $this->slugify->slugify(($name ?? $id) . '-' . $id);
    }

    private function importMenuParts(
        ZeltyItem $menu,
        Taxon $menuTaxon,
        array $productsMap,
        array $menuPartsMap,
        string $locale,
        LocalBusiness $restaurant
    ): void {
        $this->ensureRestaurantHasTaxon($restaurant, $menuTaxon);
        $childrenIndex = $this->indexChildrenByCode($menuTaxon);

        foreach ($menu->parts as $partId) {
            if (!isset($menuPartsMap[$partId])) {
                continue;
            }

            $part = $menuPartsMap[$partId];
            $sectionTaxon = $this->findOrCreateSectionTaxon($part, $partId, $menu, $childrenIndex, $menuTaxon, $locale, $restaurant);
            $this->linkProductsToTaxon($sectionTaxon, $part->dishIds, $productsMap);
        }
    }

    private function findOrCreateSectionTaxon(
        ZeltyMenuPart $part,
        string $partId,
        ZeltyItem $menu,
        array $existingChildren,
        Taxon $parent,
        string $locale,
        LocalBusiness $restaurant
    ): Taxon {
        if (isset($existingChildren[$partId])) {
            return $this->updateSectionTaxon($existingChildren[$partId], $part, $partId, $menu, $locale, $restaurant);
        }

        return $this->createSectionTaxon($part, $partId, $menu, $parent, $locale, $restaurant);
    }

    private function createSectionTaxon(
        ZeltyMenuPart $part,
        string $partId,
        ZeltyItem $menu,
        Taxon $parent,
        string $locale,
        LocalBusiness $restaurant
    ): Taxon {
        /** @var Taxon $section */
        $section = $this->taxonFactory->createNew();
        $section->setCode($partId);
        $section->setZeltyId($partId);
        $section->setZeltyInternalId($part->internalId);
        $section->setCurrentLocale($locale);
        $section->setFallbackLocale($locale);
        $section->setName(sprintf('%s - %s', $menu->name, $part->name));
        $section->setEnabled(!$menu->disabled);
        $section->setSlug($this->generateSlug($part->name, $partId));
        $section->setParent($parent);

        $this->em->persist($section);
        $this->ensureRestaurantHasTaxon($restaurant, $section);

        return $section;
    }

    private function updateSectionTaxon(
        Taxon $section,
        ZeltyMenuPart $part,
        string $partId,
        ZeltyItem $menu,
        string $locale,
        LocalBusiness $restaurant
    ): Taxon {
        $section->setCurrentLocale($locale);
        $section->setFallbackLocale($locale);
        $section->setName(sprintf('%s - %s', $menu->name, $part->name));
        $section->setEnabled(!$menu->disabled);
        $section->setSlug($this->generateSlug($part->name, $partId));
        $section->setZeltyId($partId);
        $section->setZeltyInternalId($part->internalId);
        $this->ensureRestaurantHasTaxon($restaurant, $section);

        return $section;
    }

    private function ensureRestaurantHasTaxon(LocalBusiness $restaurant, Taxon $taxon): void
    {
        if (!$restaurant->getTaxons()->contains($taxon)) {
            $restaurant->addTaxon($taxon);
        }
    }

    private function indexChildrenByCode(Taxon $taxon): array
    {
        $index = [];
        foreach ($taxon->getChildren() as $child) {
            $index[$child->getCode()] = $child;
        }
        return $index;
    }

    private function linkProductsToTaxon(Taxon $taxon, array $productIds, array $productsMap): void
    {
        $existing = $this->em->getRepository(ProductTaxon::class)->findBy(['taxon' => $taxon]);
        $existingByCode = [];
        foreach ($existing as $pt) {
            $existingByCode[$pt->getProduct()->getCode()] = $pt;
        }

        foreach ($productIds as $position => $productId) {
            if (!isset($productsMap[$productId])) {
                continue;
            }

            $product = $productsMap[$productId];

            if (isset($existingByCode[$productId])) {
                $existingByCode[$productId]->setPosition($position);
                unset($existingByCode[$productId]);
            } elseif (!$taxon->containsProduct($product)) {
                $this->createProductTaxon($taxon, $product, $position);
            }
        }

        foreach ($existingByCode as $pt) {
            $this->em->remove($pt);
        }
    }

    private function createProductTaxon(Taxon $taxon, Product $product, int $position): void
    {
        $productTaxon = new ProductTaxon();
        $productTaxon->setTaxon($taxon);
        $productTaxon->setProduct($product);
        $productTaxon->setPosition($position);
        $this->em->persist($productTaxon);
    }
}
