<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductOptions;
use AppBundle\Entity\Sylius\ProductVariant;
use AppBundle\Entity\Sylius\TaxCategory;
use AppBundle\Integration\Zelty\Dto\ZeltyItem;
use AppBundle\Sylius\Product\ProductOptionInterface;
use Cocur\Slugify\SlugifyInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;

/**
 * Maps Zelty dishes/items to Sylius products.
 */
class ZeltyProductMapper
{
    public function __construct(
        private ProductFactoryInterface $productFactory,
        private ProductVariantFactoryInterface $variantFactory,
        private EntityManagerInterface $em,
        private SlugifyInterface $slugify,
        private ZeltyImageMapper $imageMapper,
    ) {}

    /**
     * Import multiple dishes.
     *
     * @param array<ZeltyItem> $dishes Array of ZeltyItem objects
     * @param LocalBusiness $restaurant The restaurant
     * @param $optionsMap<int, ProductOptionInterface> Map of option IDs to options
     * @param string $locale The locale code
     * @param array<string,TaxCategory> $taxesMap Map of tax IDs to tax categories
     * @param TaxCategory|null $defaultTaxCategory Fallback tax category
     * @return array Map of product codes to Product entities
     */
    public function importDishes(
        array $dishes,
        LocalBusiness $restaurant,
        array $optionsMap,
        string $locale,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory = null
    ): array {
        $productMap = [];

        foreach ($dishes as $dish) {
            $product = $this->importDish($dish, $restaurant, $optionsMap, $locale, $taxesMap, $defaultTaxCategory);
            $productMap[$product->getCode()] = $product;
        }

        return $productMap;
    }

    /**
     * Get a product by its code.
     */
    public function getProductByCode(string $code): ?Product
    {
        return $this->em->getRepository(Product::class)->findOneBy(['code' => $code]);
    }

    /**
     * Import a single dish as a product.
     */
    private function importDish(
        ZeltyItem $dish,
        LocalBusiness $restaurant,
        array $optionsMap,
        string $locale,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory = null
    ): Product {
        $product = $this->findExistingProduct($dish->id);


        if ($product === null) {
            $product = $this->createDishProduct($dish, $restaurant, $locale);
        }

        $this->updateProductDetails($product, $dish);
        $this->importProductVariant($product, $dish, $taxesMap, $defaultTaxCategory);
        $this->imageMapper->importImage($product, $dish->img);

        $this->em->persist($product);
        $this->linkOptions($product, $dish, $optionsMap);

        return $product;
    }

    /**
     * Find an existing product by code.
     */
    private function findExistingProduct(string $dishId): ?Product
    {
        return $this->em->getRepository(Product::class)->findOneBy([
            'code' => $dishId
        ]);
    }

    /**
     * Create a new dish product.
     */
    private function createDishProduct(ZeltyItem $dish, LocalBusiness $restaurant, string $locale): Product
    {
        /** @var Product $product */
        $product = $this->productFactory->createNew();
        $product->setCode($dish->id);
        $product->setRestaurant($restaurant);
        $product->setSlug($this->generateProductSlug($dish));
        $product->setCurrentLocale($locale);
        $product->setFallbackLocale($locale);

        $this->em->persist($product);

        return $product;
    }

    /**
     * Generate a slug for a product.
     */
    private function generateProductSlug(ZeltyItem $dish): string
    {
        $name = $dish->name ?? $dish->id;
        return $this->slugify->slugify($name . '-' . $dish->id);
    }

    /**
     * Update product name, description and enabled status.
     */
    private function updateProductDetails(Product $product, ZeltyItem $dish): void
    {
        if ($dish->name) {
            $product->setName($dish->name);
        }

        if ($dish->description) {
            $product->setDescription($dish->description);
        }

        // The catalog is authoritative for the brand-level states, and says
        // nothing about this restaurant's own overrides, so those are left as
        // the override webhooks last set them. A dish back in the catalog is
        // by definition no longer deleted.
        $product->setZeltyBlocked(Product::ZELTY_STATE_DELETED, false);
        $product->setZeltyBlocked(Product::ZELTY_STATE_DISABLED, $dish->disabled);
        $product->setZeltyBlocked(Product::ZELTY_STATE_OUT_OF_STOCK, $dish->isSoldOut);
        $product->setEnabled($product->isZeltyAvailable());
        $product->setZeltyId($dish->id);
        $product->setZeltyInternalId($dish->internalId);
    }

    /**
     * Import or update the product variant with pricing and tax category.
     */
    private function importProductVariant(
        Product $product,
        ZeltyItem $dish,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory = null
    ): void {
        $price = $dish->price?->price ?? 0;
        $taxCategory = $this->resolveTaxCategory($dish, $taxesMap, $defaultTaxCategory);

        $variant = $this->findVariantByCode($product, $dish->id)
            ?? $this->createProductVariant($product, $dish->id, $price, $taxCategory);

        // Re-apply on every import, not just creation: a dish whose price changed in
        // Zelty since the last sync must update this same row. Matching by code
        // (instead of the old price-based lookup) is what makes that possible — see
        // findVariantByCode() for why the old lookup crashed instead.
        $variant->setPrice($price);

        // Order pages and the confirmation e-mail print the *variant* name, not the
        // product's, so a variant left unnamed shows up as a blank line. Set on every
        // import, not only on creation: variants created before this fix are still out
        // there, and nothing else would ever name them.
        if ($product->getName()) {
            $variant->setName($product->getName());
        }

        // Same reasoning for the tax category: a stale mapping bug (fixed in
        // ZeltyTaxesMapper) meant every variant used to be created with the
        // restaurant's default category regardless of the dish's own tax rule.
        // Re-apply it on every import so already-imported variants get corrected.
        if ($taxCategory !== null) {
            $variant->setTaxCategory($taxCategory);
        }
    }

    /**
     * Find the variant this mapper itself created for the dish, matched by
     * its deterministic code rather than by price.
     *
     * Matching by price (the original approach) breaks the moment a dish's
     * price actually changes in Zelty: the lookup misses the existing row
     * (still on the old price) and falls through to createProductVariant(),
     * which then tries to INSERT a second row under the same
     * "{dishId}_variant" code — a duplicate-key crash in production
     * ("Key (code)=(ZD429815_variant) already exists") once a restaurant
     * repriced a dish and re-synced. Matching by code finds the same row
     * regardless of what its price currently is, so the caller can just
     * update it instead.
     */
    private function findVariantByCode(Product $product, string $dishId): ?ProductVariant
    {
        $code = sprintf('%s_variant', $dishId);

        /** @var ProductVariant $existingVariant */
        foreach ($product->getVariants() as $existingVariant) {
            if ($existingVariant->getCode() === $code) {
                return $existingVariant;
            }
        }

        return null;
    }

    /**
     * Resolve the appropriate tax category for a dish.
     */
    private function resolveTaxCategory(
        ZeltyItem $dish,
        array $taxesMap,
        ?TaxCategory $defaultTaxCategory
    ): ?TaxCategory {
        if ($dish->taxRule?->taxId && isset($taxesMap[$dish->taxRule->taxId])) {
            return $taxesMap[$dish->taxRule->taxId];
        }

        return $defaultTaxCategory;
    }

    /**
     * Create a new product variant.
     */
    private function createProductVariant(
        Product $product,
        string $dishId,
        int $price,
        ?TaxCategory $taxCategory
    ): ProductVariant {
        /** @var ProductVariant $variant */
        $variant = $this->variantFactory->createForProduct($product);
        $variant->setCode(sprintf('%s_variant', $dishId));
        $variant->setPrice($price);

        if ($taxCategory !== null) {
            $variant->setTaxCategory($taxCategory);
        }

        //TODO: Check if done right ?
        $product->addVariant($variant);
        $this->em->persist($variant);

        return $variant;
    }

    /**
     * Link product options to the product.
     */
    private function linkOptions(Product $product, ZeltyItem $dish, array $optionsMap): void
    {
        foreach ($dish->optionIds as $zeltyOptionId) {
            if (!isset($optionsMap[$zeltyOptionId])) {
                continue;
            }

            $option = $optionsMap[$zeltyOptionId];
            $this->linkOptionToProductIfNotExists($product, $option);
        }
    }

    /**
     * Link a single option to product if not already linked.
     *
     * Linking the option to a dish says nothing about the option's *values*:
     * a value's `product` means "this choice IS that dish" (a menu part's
     * dish — see ZeltyMenuMapper), and a modifier's choices are not dishes.
     * This used to stamp the linking dish onto every unlinked value of the
     * option, so a shared modifier had all its choices claimed by whichever
     * dish happened to be imported first — "Taille pizza" on restaurant 82
     * had both its sizes pointing at the pizza "Niçoise". That link is what
     * DisabledProductListener follows, so disabling that one dish disabled
     * the choices for every dish sharing the option.
     *
     * @param ProductOptionInterface|object $option The option to link
     */
    private function linkOptionToProductIfNotExists(Product $product, $option): void
    {
        if ($product->hasOption($option)) {
            return;
        }

        $productId = $product->getId();
        $optionId = $option->getId();
        if ($productId !== null && $optionId !== null) {
            $existing = $this->em->getRepository(ProductOptions::class)->findOneBy([
                'product' => $productId,
                'option' => $optionId,
            ]);
            if ($existing !== null) {
                return;
            }
        }

        $product->addOption($option);
    }
}
