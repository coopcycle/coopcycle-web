<?php

namespace AppBundle\Integration\Zelty\Dto;

class ZeltyDishWebhookPayload
{
    public function __construct(
        public readonly string $eventName,
        /** The Zelty restaurant the event is about; Zelty broadcasts brand-wide. */
        public readonly int $restaurantId = 0,
        public readonly array $data = [],
    ) {}
}
