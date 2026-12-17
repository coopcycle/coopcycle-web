<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

/**
 * Everything a contractor needs to send us deliveries, in one string to copy:
 * our address, the OAuth credentials of the API app made for them, and the
 * secret we sign our events with.
 *
 * It holds secrets: it is shared privately, like the secrets themselves.
 *
 * @see docs/subcontracting.md
 */
final class ConnectionCode
{
    private const PREFIX = 'ccsub1.';

    public function __construct(
        public readonly string $baseUrl,
        public readonly string $clientId,
        public readonly string $clientSecret,
        public readonly string $eventSecret,
    ) {}

    public function __toString(): string
    {
        $json = json_encode([
            'url' => $this->baseUrl,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'event_secret' => $this->eventSecret,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return self::PREFIX . rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @throws \InvalidArgumentException when it is not a code, or a code this version doesn't know
     */
    public static function fromString(string $code): self
    {
        // Copied from an email or a chat, it may be cut on several lines
        $code = preg_replace('/\s+/', '', $code);

        if (!str_starts_with($code, self::PREFIX)) {
            throw new \InvalidArgumentException('Not a connection code');
        }

        $json = base64_decode(strtr(substr($code, strlen(self::PREFIX)), '-_', '+/'), true);
        $data = false === $json ? null : json_decode($json, true);

        $values = [];
        foreach (['url', 'client_id', 'client_secret', 'event_secret'] as $key) {
            if (!is_array($data) || !isset($data[$key]) || !is_string($data[$key]) || '' === $data[$key]) {
                throw new \InvalidArgumentException(sprintf('Connection code without "%s"', $key));
            }
            $values[] = $data[$key];
        }

        return new self(...$values);
    }
}
