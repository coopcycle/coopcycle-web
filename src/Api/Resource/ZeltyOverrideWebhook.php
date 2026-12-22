<?php

namespace AppBundle\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use AppBundle\Integration\Zelty\Dto\ZeltyOverrideWebhookPayload;
use AppBundle\Integration\Zelty\ZeltyOverrideWebhookProcessor;

#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/zelty/webhook/dish_override.update',
            input: ZeltyOverrideWebhookPayload::class,
            output: false,
            processor: ZeltyOverrideWebhookProcessor::class,
        ),
        new Post(
            uriTemplate: '/zelty/webhook/menu_override.update',
            input: ZeltyOverrideWebhookPayload::class,
            output: false,
            processor: ZeltyOverrideWebhookProcessor::class,
        ),
    ]
)]
class ZeltyOverrideWebhook {}
