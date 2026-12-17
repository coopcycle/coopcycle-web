<?php

namespace AppBundle\Entity\Sylius;

use AppBundle\Entity\BusinessRestaurantGroup;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Sylius\Product\ProductVariantInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityNotFoundException;
use Sylius\Component\Product\Model\ProductOptionValueInterface;
use Sylius\Component\Product\Model\ProductVariant as BaseProductVariant;
use Sylius\Component\Product\Model\ProductVariantTranslationInterface;
use Sylius\Component\Taxation\Model\TaxCategoryInterface;

class ProductVariant extends BaseProductVariant implements ProductVariantInterface
{
    /**
     * @var int
     */
    protected $price;

    /**
     * @var TaxCategoryInterface
     */
    protected $taxCategory;

    /**
     * @var BusinessRestaurantGroup
     */
    protected $businessRestaurantGroup;

    /**
     * @var ?PricingRuleSet
     */
    protected $pricingRuleSet;

    /**
     * {@inheritdoc}
     */
    public function getPrice(): ?int
    {
        return $this->price;
    }

    /**
     * {@inheritdoc}
     */
    public function setPrice(?int $price): void
    {
        $this->price = $price;
    }

    /**
     * {@inheritdoc}
     */
    public function getTaxCategory(): ?TaxCategoryInterface
    {
        return $this->taxCategory;
    }

    /**
     * {@inheritdoc}
     */
    public function setTaxCategory(?TaxCategoryInterface $category): void
    {
        $this->taxCategory = $category;
    }

    /**
     * {@inheritdoc}
     */
    public function getOptionValues(): Collection
    {
        $values = array_map(
            function (ProductVariantOptionValue $variantOptionValue) {
                return $variantOptionValue->getOptionValue();
            },
            $this->optionValues->toArray()
        );

        return new ArrayCollection($values);
    }

    /**
     * {@inheritdoc}
     */
    public function addOptionValue(ProductOptionValueInterface $optionValue): void
    {
        if (!$this->hasOptionValue($optionValue)) {

            $variantOptionValue = new ProductVariantOptionValue();
            $variantOptionValue->setVariant($this);
            $variantOptionValue->setOptionValue($optionValue);
            /* $variantOptionValue->setQuantity(1); */

            $this->optionValues->add($variantOptionValue);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function removeOptionValue(ProductOptionValueInterface $optionValue): void
    {
        if ($this->hasOptionValue($optionValue)) {
            foreach ($this->optionValues as $variantOptionValue) {
                if ($variantOptionValue->getOptionValue() === $optionValue) {
                    $this->optionValues->removeElement($variantOptionValue);
                    break;
                }
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function hasOptionValue(ProductOptionValueInterface $optionValue): bool
    {
        return $this->getOptionValues()->contains($optionValue);
    }

    public function addOptionValueWithQuantity(ProductOptionValueInterface $optionValue, int $quantity = 1): void
    {
        if ($quantity < 1) {
            return;
        }

        if ($this->hasOptionValue($optionValue)) {
            foreach ($this->optionValues as $variantOptionValue) {
                if ($variantOptionValue->getOptionValue() === $optionValue) {
                    $variantOptionValue->setQuantity($quantity);
                }
            }
        } else {
            $variantOptionValue = new ProductVariantOptionValue();
            $variantOptionValue->setVariant($this);
            $variantOptionValue->setOptionValue($optionValue);
            $variantOptionValue->setQuantity($quantity);

            $this->optionValues->add($variantOptionValue);
        }
    }

    public function getQuantityForOptionValue(ProductOptionValueInterface $optionValue): int
    {
        foreach ($this->optionValues as $variantOptionValue) {
            if ($variantOptionValue->getOptionValue() === $optionValue) {
                return $variantOptionValue->getQuantity();
            }
        }

        return 0;
    }

    public function formatQuantityForOptionValue(ProductOptionValueInterface $optionValue): int
    {
        foreach ($this->optionValues as $variantOptionValue) {
            if ($variantOptionValue->getOptionValue() === $optionValue) {
                // For percentage-based pricing, we set unit price to 1 cent and quantity to the actual price, so that the total is price * quantity
                // but in the UI we want to display simply 1
                return ProductOptionRepository::PRODUCT_OPTION_CODE_PRICE_PERCENTAGE === $optionValue->getOption()->getCode() ?
                    1 :
                    $variantOptionValue->getQuantity();
            }
        }

        return 0;
    }

    public function hasOptionValueWithQuantity(ProductOptionValueInterface $optionValue, int $quantity = 1): bool
    {
        if ($this->hasOptionValue($optionValue)) {
            foreach ($this->optionValues as $variantOptionValue) {
                if ($variantOptionValue->getOptionValue() === $optionValue && $variantOptionValue->getQuantity() === $quantity) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return mixed
     */
    public function getBusinessRestaurantGroup()
    {
        return $this->businessRestaurantGroup;
    }

    /**
     * @param mixed $businessRestaurantGroup
     *
     * @return self
     */
    public function setBusinessRestaurantGroup($businessRestaurantGroup)
    {
        $this->businessRestaurantGroup = $businessRestaurantGroup;

        return $this;
    }

    public function isBusiness(): bool
    {
        return null !== $this->businessRestaurantGroup;
    }

    public function getPricingRuleSet(): ?PricingRuleSet
    {
        return $this->pricingRuleSet;
    }

    public function setPricingRuleSet(?PricingRuleSet $pricingRuleSet): void
    {
        $this->pricingRuleSet = $pricingRuleSet;
    }

    protected function createTranslation(): ProductVariantTranslationInterface
    {
        return new ProductVariantTranslation();
    }

    /**
     * Variants are created on the fly for each combination of option values,
     * so the weight is not stored, it's computed from the product & the option values.
     * Returns null when neither the product nor the option values have a weight.
     */
    public function getWeight(): ?int
    {
        $weight = $this->getProduct()?->getWeight();

        foreach ($this->getOptionValues() as $optionValue) {
            try {
                // A disabled option value is not something the customer can
                // order, so it must not weigh anything. Note that the always-on
                // "disabled_filter" usually hides it altogether, in which case
                // the proxy throws below instead; both paths skip it.
                if (!$optionValue->isEnabled()) {
                    continue;
                }

                if (is_null($optionValue->getWeight())) {
                    continue;
                }

                $weight = ($weight ?? 0) + ($optionValue->getWeight() * $this->getQuantityForOptionValue($optionValue));
            } catch (EntityNotFoundException $e) {
                // The "disabled_filter" appends "enabled = true", so a disabled
                // option value still attached to this variant cannot be loaded.
                continue;
            }
        }

        return $weight;
    }

    public function getOptionValuesPrice(): ?int
    {
        $price = 0;
        foreach ($this->getOptionValues() as $optionValue) {
            try {
                $price += $optionValue->getPrice() * $this->getQuantityForOptionValue($optionValue);
            } catch (EntityNotFoundException $e) {
                // The "disabled_filter" appends "enabled = true", so a disabled
                // option value still attached to this variant cannot be loaded.
                continue;
            }
        }
        return $price;
    }
}
