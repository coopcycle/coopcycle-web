<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\DataType\NumRange;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductOption;
use AppBundle\Entity\Sylius\ProductOptionValue;
use AppBundle\Entity\Sylius\ProductOptions;
use AppBundle\Entity\Sylius\ProductVariant;
use AppBundle\Entity\Sylius\TaxCategory;
use AppBundle\Integration\Zelty\Dto\ZeltyItem;
use AppBundle\Integration\Zelty\Dto\ZeltyMenuPart;
use AppBundle\Integration\Zelty\Dto\ZeltyPrice;
use AppBundle\Sylius\Product\ProductOptionInterface;
use Cocur\Slugify\SlugifyInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;

/**
 * Maps Zelty menu data to Sylius products.
 */
class ZeltyMenuMapper
{
    /**
     * Entities created during the current import, indexed by code.
     * Nothing is flushed until the whole catalog has been mapped, so a
     * database lookup can't see them yet.
     *
     * @var array<string, ProductOption>
     */
    private array $optionsByCode = [];

    /**
     * @var array<string, ProductOptionValue>
     */
    private array $optionValuesByCode = [];

    /**
     * The catalog's dish items, by id. A part's choices are priced from the
     * dish, not from the part — see resolvePartChoicePrice().
     */
    private array $dishItemsById = [];

    public function __construct(
        private ProductFactoryInterface $productFactory,
        private ProductVariantFactoryInterface $variantFactory,
        private EntityManagerInterface $em,
        private SlugifyInterface $slugify,
        private ZeltyImageMapper $imageMapper,
    ) {}

    /**
     * Import multiple menus.
     *
     * @param array $menus Array of menu items
     * @param array $menuPartsMap Map of menu part IDs to menu parts
     * @param array $productsMap Map of product IDs to products
     * @param LocalBusiness $restaurant The restaurant
     * @param string $locale The locale code
     * @param array<string,TaxCategory> $taxesMap Map of tax IDs to tax categories
     * @param TaxCategory|null $defaultTaxCategory Fallback tax category
     * @param TaxCategory[] $orderedTaxCategories Base tax categories ascending by rate,
     *   used to pick the highest-taxed component when the menu has no tax_rules of its own
     * @return array Map of menu ID to menu Product
     */
    public function importMenus(
        array $menus,
        array $menuPartsMap,
        array $productsMap,
        array $optionsMap,
        LocalBusiness $restaurant,
        string $locale,
        array $taxesMap = [],
        ?TaxCategory $defaultTaxCategory = null,
        array $orderedTaxCategories = [],
        /** Dish id => the catalog item, for the per-part prices it carries. */
        array $dishItemsMap = []
    ): array {
        $menuProductMap = [];
        $this->optionsByCode = [];
        $this->optionValuesByCode = [];
        $this->dishItemsById = $dishItemsMap;

        foreach ($menus as $menu) {
            $menuProduct = $this->importMenu($menu, $menuPartsMap, $productsMap, $optionsMap, $restaurant, $locale, $taxesMap, $defaultTaxCategory, $orderedTaxCategories);
            $menuProductMap[$menu->id] = $menuProduct;
        }

        return $menuProductMap;
    }

    /**
     * Import a single menu as a product.
     */
    private function importMenu(
        ZeltyItem $menu,
        array $menuPartsMap,
        array $productsMap,
        array $optionsMap,
        LocalBusiness $restaurant,
        string $locale,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory = null,
        array $orderedTaxCategories = []
    ): Product {
        $product = $this->findExistingMenuProduct($menu->id);

        if ($product === null) {
            $product = $this->createMenuProduct($menu, $restaurant, $locale);
        }

        $this->updateProductDetails($product, $menu);
        $this->importMenuVariant($product, $menu, $menuPartsMap, $productsMap, $taxesMap, $defaultTaxCategory, $orderedTaxCategories);
        $this->imageMapper->importImage($product, $menu->img);
        $this->importMenuPartsAsOptions($product, $menu, $menuPartsMap, $productsMap, $optionsMap, $restaurant, $locale);

        $this->em->persist($product);

        return $product;
    }

    /**
     * Find an existing menu product by code.
     */
    private function findExistingMenuProduct(string $menuId): ?Product
    {
        return $this->em->getRepository(Product::class)->findOneBy([
            'code' => $menuId,
        ]);
    }


    /**
     * Create a new menu product.
     */
    private function createMenuProduct(ZeltyItem $menu, LocalBusiness $restaurant, string $locale): Product
    {
        /** @var Product $product */
        $product = $this->productFactory->createNew();
        $product->setCode($menu->id);
        $product->setRestaurant($restaurant);
        $product->setSlug($this->generateMenuSlug($menu));
        $product->setCurrentLocale($locale);
        $product->setFallbackLocale($locale);
        $product->setEnabled(!$menu->disabled && !$menu->isSoldOut);

        $this->em->persist($product);

        return $product;
    }

    /**
     * Generate a slug for a menu product.
     */
    private function generateMenuSlug(ZeltyItem $menu): string
    {
        $name = $menu->name ?? $menu->id;
        return $this->slugify->slugify($name . '-' . $menu->id);
    }


    /**
     * Update product name, description and enabled status.
     */
    private function updateProductDetails(Product $product, ZeltyItem $menu): void
    {
        if ($menu->name) {
            $product->setName($menu->name);
        }

        if ($menu->description) {
            $product->setDescription($menu->description);
        }

        // The catalog is authoritative for the brand-level states, and says
        // nothing about this restaurant's own overrides, so those are left as
        // the override webhooks last set them. A dish back in the catalog is
        // by definition no longer deleted.
        $product->setZeltyBlocked(Product::ZELTY_STATE_DELETED, false);
        $product->setZeltyBlocked(Product::ZELTY_STATE_DISABLED, $menu->disabled);
        $product->setZeltyBlocked(Product::ZELTY_STATE_OUT_OF_STOCK, $menu->isSoldOut);
        $product->setEnabled($product->isZeltyAvailable());
        $product->setZeltyId($menu->id);
        $product->setZeltyInternalId($menu->internalId);
    }

    /**
     * Import or update the menu variant with pricing and tax category.
     */
    private function importMenuVariant(
        Product $product,
        ZeltyItem $menu,
        array $menuPartsMap,
        array $productsMap,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory = null,
        array $orderedTaxCategories = []
    ): void {
        $price = $menu->price?->price ?? 0;
        $taxCategory = $this->resolveTaxCategory($menu, $menuPartsMap, $productsMap, $taxesMap, $defaultTaxCategory, $orderedTaxCategories);
        $variant = $this->findMenuVariant($product, $menu->id);

        if ($variant === null) {
            $variant = $this->createMenuVariant($product, $menu->id, $price, $taxCategory);
        } else {
            $variant->setPrice($price);
        }

        // Order pages and the confirmation e-mail print the variant name, not the
        // product's — see ZeltyProductMapper::importProductVariant().
        if ($product->getName()) {
            $variant->setName($product->getName());
        }

        // Same reasoning as ZeltyProductMapper::importProductVariant(): re-apply on
        // every import so a variant created before the tax-mapping fix gets corrected.
        if ($taxCategory !== null) {
            $variant->setTaxCategory($taxCategory);
        }
    }

    /**
     * Find the variant this mapper itself created for the menu, matched by
     * its deterministic code rather than picking Collection::first().
     *
     * A menu product is only ever supposed to carry the single variant
     * createMenuVariant() makes, but nothing stops an admin from adding
     * another one by hand through the product edit form (ProductType has its
     * own "add variant" flow). If that ever happens, first() can silently
     * return the wrong one — a re-import would then update a variant no
     * order actually references, while the one orders use for tax
     * resolution stays on its old (pre-fix) category forever. Matching by
     * code closes that gap.
     */
    private function findMenuVariant(Product $product, string $menuId): ?ProductVariant
    {
        $code = sprintf('%s_variant', $menuId);

        foreach ($product->getVariants() as $variant) {
            // getVariants() is typed to the base ProductVariantInterface; the
            // instanceof narrows it back to our own entity for PHPStan.
            if ($variant instanceof ProductVariant && $variant->getCode() === $code) {
                return $variant;
            }
        }

        return null;
    }

    /**
     * Resolve the appropriate tax category for a menu.
     *
     * Zelty never actually sends tax_rules on a menu item (only its component
     * dishes carry one), so the first branch below is dead in practice today —
     * kept in case Zelty starts sending it, and to mirror
     * ZeltyProductMapper::resolveTaxCategory() for a dish.
     *
     * Absent that, a menu bundles dishes that can each carry a different rate
     * (e.g. a 10% burger with a 5.5% drink); flattening it to the catalog's
     * lowest default rate under-collects tax on the food portion. As a
     * stopgap short of splitting adjustments per component, tax the whole
     * menu at its highest-rated component instead.
     */
    private function resolveTaxCategory(
        ZeltyItem $menu,
        array $menuPartsMap,
        array $productsMap,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory,
        array $orderedTaxCategories = []
    ): ?TaxCategory {
        if ($menu->taxRule?->taxId && isset($taxesMap[$menu->taxRule->taxId])) {
            return $taxesMap[$menu->taxRule->taxId];
        }

        $componentCategory = $this->resolveHighestComponentTaxCategory(
            $menu,
            $menuPartsMap,
            $productsMap,
            $orderedTaxCategories
        );

        if ($componentCategory !== null) {
            return $componentCategory;
        }

        return $defaultTaxCategory;
    }

    /**
     * Walk every dish reachable from the menu's parts and return the tax
     * category of whichever one ranks highest in $orderedTaxCategories
     * (ascending by rate). Returns null if no component resolved to a known
     * category, so the caller can fall back to the restaurant's default.
     */
    private function resolveHighestComponentTaxCategory(
        ZeltyItem $menu,
        array $menuPartsMap,
        array $productsMap,
        array $orderedTaxCategories
    ): ?TaxCategory {
        if (empty($orderedTaxCategories)) {
            return null;
        }

        $highestRank = -1;
        $highestCategory = null;

        foreach ($menu->parts as $partId) {
            $part = $menuPartsMap[$partId] ?? null;

            if ($part === null) {
                continue;
            }

            foreach ($part->dishIds as $dishId) {
                $dishProduct = $productsMap[$dishId] ?? null;
                $variant = $dishProduct?->getVariants()->first();
                $category = $variant?->getTaxCategory();

                if ($category === null) {
                    continue;
                }

                $rank = $this->rankOfTaxCategory($category, $orderedTaxCategories);

                if ($rank > $highestRank) {
                    $highestRank = $rank;
                    $highestCategory = $category;
                }
            }
        }

        return $highestCategory;
    }

    /**
     * Position of $category within $orderedTaxCategories (ascending by rate),
     * or -1 if not found — e.g. a dish left with a non-base tax category.
     */
    private function rankOfTaxCategory(TaxCategory $category, array $orderedTaxCategories): int
    {
        foreach ($orderedTaxCategories as $rank => $candidate) {
            if ($candidate === $category || $candidate->getCode() === $category->getCode()) {
                return $rank;
            }
        }

        return -1;
    }

    /**
     * Create a new menu variant.
     */
    private function createMenuVariant(
        Product $product,
        string $menuId,
        int $price,
        ?TaxCategory $taxCategory
    ): ProductVariant {
        /** @var ProductVariant $variant */
        $variant = $this->variantFactory->createForProduct($product);
        $variant->setCode(sprintf('%s_variant', $menuId));
        $variant->setPrice($price);

        if ($taxCategory !== null) {
            $variant->setTaxCategory($taxCategory);
        }

        $product->addVariant($variant);
        $this->em->persist($variant);

        return $variant;
    }

    /**
     * Import menu parts as product options.
     */
    private function importMenuPartsAsOptions(
        Product $menuProduct,
        ZeltyItem $menu,
        array $menuPartsMap,
        array $productsMap,
        array $optionsMap,
        LocalBusiness $restaurant,
        string $locale
    ): void {
        $existingOptions = $this->indexOptionsByCode($menuProduct);

        foreach ($menu->parts as $partId) {
            if (!isset($menuPartsMap[$partId])) {
                continue;
            }

            $part = $menuPartsMap[$partId];
            $option = $this->getOrCreateMenuPartOption($part, $partId, $existingOptions, $restaurant, $locale);
            $this->applyPartChoiceRules($option, $part);
            $this->linkOptionToProduct($menuProduct, $option);
            $partOptionValues = $this->importPartOptionValues($option, $part, $menu, $productsMap, $locale);

            foreach ($part->dishIds as $dishId) {
                if (!isset($productsMap[$dishId])) {
                    continue;
                }
                $dishProduct = $productsMap[$dishId];
                $partOptionValue = $partOptionValues[$dishId] ?? null;

                foreach ($dishProduct->getOptions() as $dishOption) {
                    $this->linkOptionToProduct($menuProduct, $dishOption, false);

                    if ($partOptionValue !== null) {
                        foreach ($dishOption->getValues() as $dishOptionValue) {
                            $this->linkOptionValueDependency($dishOptionValue, $partOptionValue);
                        }
                    }
                }
            }
        }
    }

    /**
     * Make $dishOptionValue depend on $partOptionValue, unless it already does.
     *
     * The global DisabledFilter adds "enabled = true" to all ProductOptionValue queries,
     * and Doctrine applies it when it loads a many-to-many collection too. Part option
     * values of a disabled menu are stored with enabled=false, so they are missing from
     * the hydrated "dependsOn" collection: contains() says no, add() inserts the row a
     * second time, and the join table's primary key rejects it on re-import. Load the
     * collection with the filter off so disabled values are visible.
     */
    private function linkOptionValueDependency(
        ProductOptionValue $dishOptionValue,
        ProductOptionValue $partOptionValue
    ): void {
        $dependsOn = $dishOptionValue->getDependsOn();

        $alreadyLinked = $this->withoutDisabledFilter(function () use ($dependsOn, $partOptionValue) {
            if ($dependsOn instanceof PersistentCollection && !$dependsOn->isInitialized()) {
                $dependsOn->initialize();
            }

            return $dependsOn->contains($partOptionValue);
        });

        if (!$alreadyLinked) {
            $dependsOn->add($partOptionValue);
        }
    }

    /**
     * Index existing options by their code.
     */
    private function indexOptionsByCode(Product $menuProduct): array
    {
        $existingOptions = [];
        foreach ($menuProduct->getOptions() as $option) {
            $existingOptions[$option->getCode()] = $option;
        }
        return $existingOptions;
    }

    /**
     * Get or create a product option for a menu part.
     */
    private function getOrCreateMenuPartOption(
        ZeltyMenuPart $part,
        string $partId,
        array $existingOptions,
        LocalBusiness $restaurant,
        string $locale
    ): ProductOption {
        $optionCode = $partId;

        if (isset($existingOptions[$optionCode])) {
            return $existingOptions[$optionCode];
        }

        // A menu part can be shared by several menus of the same catalog.
        if (isset($this->optionsByCode[$optionCode])) {
            return $this->optionsByCode[$optionCode];
        }

        $option = $this->em->getRepository(ProductOption::class)->findOneBy([
            'code' => $optionCode,
        ]);

        if ($option === null) {
            $option = $this->createMenuPartOption($part, $partId, $restaurant, $locale);
        }

        $this->optionsByCode[$optionCode] = $option;

        return $option;
    }

    /**
     * Carry the part's minimum_choices/maximum_choices onto the option.
     *
     * Without this a part is left on ProductOption's defaults — additional
     * false, no valuesRange — and the plain radio-style code path is
     * hardcoded to require exactly one selection regardless of valuesRange
     * (see js/.../useProductOptions.js:isMandatory/isValid). Every part was
     * therefore mandatory, including the "Un accompagnement ?" /
     * "Nos boissons" kind that Zelty sends as minimum_choices 0.
     *
     * Mirrors ZeltyOptionMapper::resolveAdditional() for a dish option: only
     * a genuinely mandatory single pick (min >= 1 and max <= 1) matches the
     * radio path's semantics; anything else needs the "additional" path so
     * the range is actually honored.
     *
     * Re-applied on every import, not just at creation, so a part already
     * synced with the wrong range gets corrected — same reasoning as
     * ZeltyOptionMapper::importOption().
     */
    private function applyPartChoiceRules(ProductOption $option, ZeltyMenuPart $part): void
    {
        $option->setValuesRange(
            (new NumRange())
                ->setLower($part->minChoices)
                ->setUpper($part->maxChoices)
        );

        $option->setAdditional(!($part->minChoices >= 1 && $part->maxChoices <= 1));
    }

    /**
     * Create a new product option for a menu part.
     */
    private function createMenuPartOption(
        ZeltyMenuPart $part,
        string $partId,
        LocalBusiness $restaurant,
        string $locale
    ): ProductOption {
        /** @var ProductOption $option */
        $option = new ProductOption();
        $option->setCode($partId);
        $option->setPosition(0);
        $option->setRestaurant($restaurant);
        $option->setCurrentLocale($locale);
        $option->setFallbackLocale($locale);

        if ($part->name) {
            $option->setName($part->name);
        }

        $this->em->persist($option);

        return $option;
    }

    /**
     * Link a product option to a menu product if not already linked.
     */
    private function linkOptionToProduct(Product $menuProduct, ProductOption $option, bool $enabled = true): void
    {
        $productId = $menuProduct->getId();
        $optionId = $option->getId();

        if ($productId !== null && $optionId !== null) {
            // The global DisabledFilter adds "enabled = true" to all ProductOptions queries.
            // Dish options linked to menus use enabled=false (hidden from menu display), so the
            // filter would hide them — causing hasOption() and findOneBy() to both miss the
            // existing record on re-push, and addOption() to try inserting a duplicate row.
            $existing = $this->withoutDisabledFilter(fn () =>
                $this->em->getRepository(ProductOptions::class)->findOneBy([
                    'product' => $productId,
                    'option'  => $optionId,
                ])
            );

            if ($existing !== null) {
                $existing->setEnabled($enabled);
                return;
            }
        }

        $menuProduct->addOption($option);

        if (!$enabled) {
            foreach ($menuProduct->getProductOptions() as $po) {
                if ($po->getOption() === $option) {
                    $po->setEnabled(false);
                    break;
                }
            }
        }
    }

    /**
     * Import option values for a menu part.
     */
    private function importPartOptionValues(
        ProductOption $option,
        ZeltyMenuPart $part,
        ZeltyItem $menu,
        array $productsMap,
        string $locale
    ): array {
        $existingValues = $this->indexOptionValuesByCode($option);
        $partOptionValues = [];

        foreach ($part->dishIds as $position => $dishId) {
            $valueCode = sprintf('%s_%s', $part->id, $dishId);
            $value = $this->getOrCreatePartOptionValue($valueCode, $dishId, $existingValues, $productsMap, $menu, $locale);
            $this->applyPartOptionValueState($value, $option, $part, $menu, $dishId, $productsMap);

            if (!$option->getValues()->contains($value)) {
                $option->addValue($value);
            }
            $partOptionValues[$dishId] = $value;
        }

        return $partOptionValues;
    }

    /**
     * Index option values by their code.
     */
    private function indexOptionValuesByCode(ProductOption $option): array
    {
        $existingValues = [];
        foreach ($option->getValues() as $value) {
            $existingValues[$value->getCode()] = $value;
        }
        return $existingValues;
    }

    /**
     * Get or create an option value for a part's dish.
     */
    private function getOrCreatePartOptionValue(
        string $valueCode,
        string $dishId,
        array $existingValues,
        array $productsMap,
        ZeltyItem $menu,
        string $locale
    ): ProductOptionValue {
        if (isset($existingValues[$valueCode])) {
            $this->updateExistingOptionValueMetadata($existingValues[$valueCode], $dishId, $productsMap);
            return $existingValues[$valueCode];
        }

        return $this->createPartOptionValue($valueCode, $dishId, $productsMap, $menu, $locale);
    }

    /**
     * Refresh the state a part option value takes from the catalog — applied
     * on creation and on every re-import alike.
     *
     * `enabled` used to be derived from the *menu's* disabled flag, and only
     * at creation time. That ignored the dish actually being offered, so a
     * dish disabled in Zelty stayed selectable inside every menu listing it;
     * and being create-only, nothing ever corrected a value once it existed.
     *
     * The dish's own state is read off the Product the dish mapper just
     * imported — ZeltyProductMapper::updateProductDetails() sets enabled from
     * the dish's `disabled` — so an availability webhook toggle is reflected
     * here too. Dishes are imported before menus (see ZeltyImportService).
     * A dish the catalog does not carry is left alone rather than hidden.
     */
    private function applyPartOptionValueState(
        ProductOptionValue $value,
        ProductOption $option,
        ZeltyMenuPart $part,
        ZeltyItem $menu,
        string $dishId,
        array $productsMap
    ): void {
        $dishProduct = $productsMap[$dishId] ?? null;
        $dishEnabled = $dishProduct === null || $dishProduct->isEnabled();

        $value->setEnabled(!$menu->disabled && !$part->disabled && $dishEnabled);

        $price = $this->resolvePartChoicePrice($part, $dishId);
        $value->setPrice($price);

        // Switched on only, never off: one free choice in the group must not
        // drag the whole option back to a flat price — same rule as
        // ZeltyOptionMapper::applyZeltyState().
        if ($price > 0) {
            $option->setStrategy(ProductOptionInterface::STRATEGY_OPTION_VALUE);
        }
    }

    /**
     * What a dish costs as a choice inside one menu part.
     *
     * Zelty does not price this on the part. It prices it on the dish, as an
     * entry in its own price.overrides keyed by that part — "COLA 390 on its
     * own, 450 inside Nos boissons" — and the override replaces the base
     * price rather than adding to it. Bioburger's live catalog carries one
     * for every dish of every part, 38 of them differing from the a la carte
     * price.
     *
     * Reading the part's price instead, as this did, made every choice free:
     * menuParts[].price is 0 throughout the catalog, because it is not where
     * the supplement lives. It stays as the fallback for a part that somehow
     * carries one.
     */
    private function resolvePartChoicePrice(ZeltyMenuPart $part, string $dishId): int
    {
        $dish = $this->dishItemsById[$dishId] ?? null;

        $override = $dish?->price?->overrideFor(ZeltyPrice::CONTEXT_MENU_PART, $part->id);

        if ($override !== null) {
            return $override;
        }

        return $part->price->price ?? 0;
    }

    /**
     * Update metadata on an existing option value.
     */
    private function updateExistingOptionValueMetadata(
        ProductOptionValue $value,
        string $dishId,
        array $productsMap
    ): void {
        $value->setZeltyId($dishId);
        $value->setZeltyInternalId(isset($productsMap[$dishId]) ? $productsMap[$dishId]->getZeltyInternalId() : null);

        if (isset($productsMap[$dishId])) {
            $value->setProduct($productsMap[$dishId]);
        }
    }

    /**
     * Create a new option value for a part's dish.
     *
     * @return ProductOptionValue The created or existing option value
     */
    private function createPartOptionValue(
        string $valueCode,
        string $dishId,
        array $productsMap,
        ZeltyItem $menu,
        string $locale
    ): ProductOptionValue {
        if (isset($this->optionValuesByCode[$valueCode])) {
            return $this->optionValuesByCode[$valueCode];
        }

        // Values belonging to a disabled menu are stored with enabled=false, and the
        // global DisabledFilter would hide them here, leading to a duplicate insert.
        /** @var ProductOptionValue|null $value */
        $value = $this->withoutDisabledFilter(fn () =>
            $this->em->getRepository(ProductOptionValue::class)->findOneBy([
                'code' => $valueCode,
            ])
        );

        if ($value === null) {
            $value = new ProductOptionValue();
            $value->setCode($valueCode);
            $value->setCurrentLocale($locale);
            $value->setFallbackLocale($locale);

            [$dishName] = $this->extractDishInfo($dishId, $productsMap);
            $value->setValue($dishName ?? $dishId);

            // enabled/price are applied by applyPartOptionValueState(), which
            // runs for new and existing values alike.
            $this->em->persist($value);
        }

        // Whether just created or found via the filter-bypassed lookup above
        // (e.g. a previously-disabled value hidden from $option->getValues()),
        // refresh metadata including the product link so a re-import backfills
        // it on values created before this link existed.
        $this->updateExistingOptionValueMetadata($value, $dishId, $productsMap);

        $this->optionValuesByCode[$valueCode] = $value;

        return $value;
    }

    /**
     * Extract dish name and metadata from products map.
     *
     * @return array{string|null, array<string, string>} Tuple of [dishName, metadata]
     */
    private function extractDishInfo(string $dishId, array $productsMap): array
    {
        if (!isset($productsMap[$dishId])) {
            return [null, []];
        }

        $dishProduct = $productsMap[$dishId];
        $metadata = [
            'dish_id' => $dishId,
            'dish_code' => $dishProduct->getCode(),
        ];

        return [$dishProduct->getName(), $metadata];
    }

    /**
     * Run a lookup with the global DisabledFilter turned off, so rows with
     * enabled=false are visible.
     */
    private function withoutDisabledFilter(callable $callback)
    {
        $filters = $this->em->getFilters();
        $filterActive = $filters->isEnabled('disabled_filter');

        if ($filterActive) {
            $filters->disable('disabled_filter');
        }

        try {
            return $callback();
        } finally {
            if ($filterActive) {
                $filters->enable('disabled_filter');
            }
        }
    }
}
