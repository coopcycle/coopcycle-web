<?php

namespace AppBundle\Integration\Zelty;

/**
 * Zelty refused an order push with a validation error.
 *
 * Zelty answers a refused push with a body shaped like:
 *
 *     {"errors":{"items[2]":"Cannot find dish...",
 *                "total":"Does not match calculated total: 3500"},
 *      "errno":71,"errmsg":"Erreurs de validation"}
 *
 * The decoded errors are kept alongside the raw body so a caller can act on a
 * specific failure instead of matching on the exception message. The message
 * itself is unchanged from when this was a plain RuntimeException, so existing
 * log and Sentry grouping is undisturbed.
 */
class ZeltyOrderRejectedException extends \RuntimeException
{
    /** @var array<string, string> */
    private array $errors;

    public function __construct(private readonly string $body, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Zelty order push failed: %s', $body), 0, $previous);

        $decoded = json_decode($body, true);
        $errors = is_array($decoded) ? ($decoded['errors'] ?? []) : [];

        $this->errors = is_array($errors) ? $errors : [];
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, string> keyed by the field Zelty complained about
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * True when Zelty could not resolve one of the dishes we sent.
     *
     * Zelty reports it per line, as "items[2]" => "Cannot find dish...", and
     * does not say which id it choked on — only that some line is unknown.
     */
    public function hasUnknownDish(): bool
    {
        foreach ($this->errors as $field => $message) {
            if (str_starts_with((string) $field, 'items[') && str_contains((string) $message, 'Cannot find dish')) {
                return true;
            }
        }

        return false;
    }
}
