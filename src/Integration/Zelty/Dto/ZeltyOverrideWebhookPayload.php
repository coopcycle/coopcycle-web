<?php

namespace AppBundle\Integration\Zelty\Dto;

/**
 * A dish_override.update or menu_override.update event.
 *
 * An override is how Zelty varies a brand-level item for one restaurant:
 * the brand defines the dish once, and each location can reprice it or turn
 * it off without touching the others. Nothing else in the integration sees
 * these — the catalog endpoint returns brand-level items — so before this
 * existed a dish switched off for one location only stayed on sale on
 * CoopCycle indefinitely, with no event that could ever correct it.
 *
 * Unlike the other events the payload is a single object, not a collection.
 */
class ZeltyOverrideWebhookPayload
{
    public const EVENT_DISH = 'dish_override.update';
    public const EVENT_MENU = 'menu_override.update';

    public function __construct(
        public readonly string $eventName,
        /** Envelope restaurant; null when the subscription uses a brand API key. */
        public readonly ?int $envelopeRestaurantId = null,
        /** Restaurant named inside data; required by Zelty, and the reliable one. */
        public readonly ?int $dataRestaurantId = null,
        public readonly ?int $itemId = null,
        /** Nullable by spec: null means no override is set, not "not disabled". */
        public readonly ?bool $disable = null,
    ) {}

    public function isDish(): bool
    {
        return $this->eventName === self::EVENT_DISH;
    }

    /**
     * Which restaurant the override is about.
     *
     * Zelty documents the envelope's restaurant_id as null for a subscription
     * created with a brand API key, and says to use the identifiers inside
     * data in that case. data's is required by the schema, so it is preferred
     * outright and the envelope is only a fallback.
     */
    public function resolveRestaurantId(): ?int
    {
        return $this->dataRestaurantId ?: $this->envelopeRestaurantId;
    }
}
