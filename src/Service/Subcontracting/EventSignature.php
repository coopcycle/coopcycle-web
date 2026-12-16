<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

/**
 * Signs the events coops send each other, like our webhooks:
 * base64 of the HMAC-SHA256 of the raw body, in the X-CoopCycle-Signature header.
 */
class EventSignature
{
    public const HEADER = 'X-CoopCycle-Signature';

    public static function sign(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    public static function isValid(string $body, string $secret, ?string $signature): bool
    {
        if (empty($signature) || empty($secret)) {
            return false;
        }

        return hash_equals(self::sign($body, $secret), $signature);
    }
}
