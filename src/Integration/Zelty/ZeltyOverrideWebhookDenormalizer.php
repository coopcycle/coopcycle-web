<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Integration\Zelty\Dto\ZeltyOverrideWebhookPayload;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

class ZeltyOverrideWebhookDenormalizer implements DenormalizerInterface
{
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): ZeltyOverrideWebhookPayload
    {
        $eventName = $data['event_name'] ?? '';
        $payload   = $data['data'] ?? [];

        // dish_override.update documents dish_id and id_dish as aliases of
        // each other, and ships the alias in its own example; menu_override
        // only ever uses id_menu.
        $itemId = $payload['id_dish']
            ?? $payload['dish_id']
            ?? $payload['id_menu']
            ?? $payload['menu_id']
            ?? null;

        $dataRestaurantId = $payload['id_restaurant'] ?? $payload['restaurant_id'] ?? null;

        return new ZeltyOverrideWebhookPayload(
            eventName: $eventName,
            envelopeRestaurantId: isset($data['restaurant_id']) ? (int) $data['restaurant_id'] : null,
            dataRestaurantId: $dataRestaurantId !== null ? (int) $dataRestaurantId : null,
            itemId: $itemId !== null ? (int) $itemId : null,
            disable: array_key_exists('disable', $payload) && $payload['disable'] !== null
                ? (bool) $payload['disable']
                : null,
        );
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $type === ZeltyOverrideWebhookPayload::class;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [ZeltyOverrideWebhookPayload::class => true];
    }
}
