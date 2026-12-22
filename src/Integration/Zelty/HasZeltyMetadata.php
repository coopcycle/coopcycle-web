<?php

namespace AppBundle\Integration\Zelty;

/**
 * Trait for entities that hold Zelty external reference metadata.
 */
trait HasZeltyMetadata
{
    /**
     * @var array|null
     */
    private ?array $metadata = null;

    /**
     * Get all metadata.
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    /**
     * Set metadata array.
     */
    public function setMetadata(?array $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function getZeltyId(): ?string
    {
        return $this->metadata['zelty_id'] ?? null;
    }

    public function setZeltyId(?string $id): self
    {
        $this->metadata['zelty_id'] = $id;

        return $this;
    }

    public function hasZeltyId(): bool
    {
        return isset($this->metadata['zelty_id']) && $this->metadata['zelty_id'] !== null;
    }

    /**
     * Which Zelty catalog this entity was imported from. A restaurant can
     * import several, and telling them apart is what keeps one catalog's
     * import from disabling another's products.
     */
    public function getZeltyCatalogId(): ?string
    {
        return $this->metadata['zelty_catalog_id'] ?? null;
    }

    public function setZeltyCatalogId(?string $catalogId): self
    {
        $this->metadata['zelty_catalog_id'] = $catalogId;

        return $this;
    }

    public function getZeltyInternalId(): ?string
    {
        return $this->metadata['zelty_internal_id'] ?? null;
    }

    public function setZeltyInternalId(?string $internalId): self
    {
        $this->metadata['zelty_internal_id'] = $internalId;

        return $this;
    }

    /**
     * The reasons Zelty can withhold an item, each tracked on its own.
     *
     * These are independent and can hold at once, and each arrives on its own
     * webhook. Collapsing them straight into `enabled` loses the others: a
     * restock (dish.availability_update with outofstock=false) used to switch
     * `enabled` back on for a dish the restaurant had deliberately disabled,
     * because the only state the restock knew about was its own.
     *
     * So each reason is stored separately and `enabled` is derived from all of
     * them by isZeltyAvailable(). Writers set their own reason and never look
     * at the others.
     */
    public const ZELTY_STATE_DELETED           = 'deleted';
    public const ZELTY_STATE_DISABLED          = 'disabled';
    public const ZELTY_STATE_OUT_OF_STOCK      = 'out_of_stock';
    public const ZELTY_STATE_OVERRIDE_DISABLED = 'override_disabled';

    private const ZELTY_STATES = [
        self::ZELTY_STATE_DELETED,
        self::ZELTY_STATE_DISABLED,
        self::ZELTY_STATE_OUT_OF_STOCK,
        self::ZELTY_STATE_OVERRIDE_DISABLED,
    ];

    /**
     * Record one reason. Null means Zelty said nothing about this reason, so
     * the stored value is left alone — the override payloads send a nullable
     * `disable`, where null is "no override set", not "not disabled".
     */
    public function setZeltyBlocked(string $state, ?bool $blocked): self
    {
        if ($blocked === null) {
            return $this;
        }

        if (!in_array($state, self::ZELTY_STATES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown Zelty state "%s"', $state));
        }

        $this->metadata['zelty_state'][$state] = $blocked;

        return $this;
    }

    public function isZeltyBlocked(string $state): bool
    {
        return (bool) ($this->metadata['zelty_state'][$state] ?? false);
    }

    /**
     * Whether the item should be on sale, given everything Zelty has told us.
     *
     * Callers pass this to setEnabled(). It is deliberately not called from
     * here: ProductOption uses this trait and has no enabled flag at all.
     */
    public function isZeltyAvailable(): bool
    {
        foreach (self::ZELTY_STATES as $state) {
            if ($this->isZeltyBlocked($state)) {
                return false;
            }
        }

        return true;
    }
}
