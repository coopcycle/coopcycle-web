<?php

namespace AppBundle\Integration\Zelty\Dto;

class ZeltyPrice
{
    public const CONTEXT_MENU_PART = 'menu_part';
    public const CONTEXT_MODE      = 'mode';
    public const CONTEXT_TAG       = 'tag';

    public function __construct(
        public readonly int $price,
        //NOTE: Might remove isFixed & preventDiscounts
        public readonly bool $isFixed = true,
        public readonly bool $preventDiscounts = false,
        /**
         * What this item costs in a particular context, rather than on its
         * own. Each entry is {"context": {"type": ..., "value": ...},
         * "price": n}, where type is one of the CONTEXT_* constants:
         *
         *  - menu_part: the price of this dish when picked inside that part,
         *    which is how Zelty expresses a menu supplement. Often 0, meaning
         *    the menu price covers it, and sometimes more or less than the
         *    a la carte price.
         *  - mode: the price on a particular service channel.
         *  - tag: the price when ordered under a category.
         *
         * An override replaces the base price outright; it is not added to
         * it.
         */
        public readonly array $overrides = [],
    ) {}

    /**
     * The price for one context, or null when this item has no override for
     * it and the base price stands.
     */
    public function overrideFor(string $contextType, string $contextValue): ?int
    {
        foreach ($this->overrides as $override) {
            if (!is_array($override) || !isset($override['price'])) {
                continue;
            }

            $context = $override['context'] ?? [];

            if (($context['type'] ?? null) !== $contextType) {
                continue;
            }

            if ((string) ($context['value'] ?? '') !== $contextValue) {
                continue;
            }

            return (int) $override['price'];
        }

        return null;
    }
}
