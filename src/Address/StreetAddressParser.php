<?php

namespace AppBundle\Address;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Splits a one-line address into its street-level part and the administrative
 * components (postcode, city, country…) that usually follow it.
 *
 * This is needed because AppBundle\Service\Geocoder stores a *formatted*
 * address in Address::$streetAddress ("64 Rue Alexandre Dumas, 75011 Paris,
 * France"), while most partner APIs expect a street-only field next to
 * separate postcode/city fields — sending the formatted address there makes
 * them see the postcode and city twice.
 *
 * Parsing is delegated to libpostal (https://github.com/pelias/libpostal-service),
 * which we host as an HTTP API. libpostal lowercases the values it returns, so
 * we only use it to locate each component inside the input, and then slice the
 * *original* string, which keeps casing, accents and punctuation intact.
 *
 * When libpostal is unreachable or returns nothing usable, we fall back to a
 * purely textual heuristic based on the postcode and city we already know.
 */
class StreetAddressParser
{
    /**
     * libpostal labels that belong to the street-level part of an address.
     *
     * @see https://github.com/openvenues/libpostal#parser-labels
     */
    private const STREET_LABELS = [
        'house',
        'category',
        'near',
        'house_number',
        'road',
        'unit',
        'level',
        'staircase',
        'entrance',
        'po_box',
    ];

    private const POSTCODE_LABEL = 'postcode';

    private const CITY_LABEL = 'city';

    private LoggerInterface $logger;

    public function __construct(
        private HttpClientInterface $libpostalClient,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @param string|null $postalCode the postcode we already know, if any
     * @param string|null $city       the city we already know, if any
     */
    public function parse(?string $streetAddress, ?string $postalCode = null, ?string $city = null): ParsedAddress
    {
        $streetAddress = trim((string) $streetAddress);

        if ('' === $streetAddress) {
            return new ParsedAddress('', $postalCode, $city);
        }

        $components = $this->locateComponents($streetAddress);

        if (empty($components)) {
            return new ParsedAddress(
                $this->stripKnownComponents($streetAddress, $postalCode, $city),
                $postalCode,
                $city
            );
        }

        $street = $this->sliceStreet($streetAddress, $components);

        if ('' === $street) {
            // Nothing recognized as street-level: better to send the address
            // unchanged than to send an empty one.
            return new ParsedAddress(
                $this->stripKnownComponents($streetAddress, $postalCode, $city),
                $postalCode ?: $this->componentValue($streetAddress, $components, self::POSTCODE_LABEL),
                $city ?: $this->componentValue($streetAddress, $components, self::CITY_LABEL)
            );
        }

        return new ParsedAddress(
            $street,
            $postalCode ?: $this->componentValue($streetAddress, $components, self::POSTCODE_LABEL),
            $city ?: $this->componentValue($streetAddress, $components, self::CITY_LABEL)
        );
    }

    /**
     * Asks libpostal to parse the address, then locates every component it
     * found inside the original string.
     *
     * Components are matched one after the other, each starting where the
     * previous one ended, so that a value appearing twice (e.g. "France" in
     * "5 Avenue Anatole France, 75007 Paris, France") is matched at the right
     * place instead of the first one.
     *
     * @return array<int, array{label: string, start: int, end: int}>
     */
    private function locateComponents(string $streetAddress): array
    {
        $parsed = $this->requestParse($streetAddress);

        if (empty($parsed)) {
            return [];
        }

        $haystack = mb_strtolower($streetAddress);

        $components = [];
        $offset = 0;

        foreach ($parsed as $component) {

            if (!is_array($component)) {
                continue;
            }

            $label = (string) ($component['label'] ?? '');
            $value = (string) ($component['value'] ?? '');

            if ('' === $label || '' === $value) {
                continue;
            }

            $position = mb_strpos($haystack, mb_strtolower($value), $offset);

            if (false === $position) {
                continue;
            }

            $end = $position + mb_strlen($value);

            $components[] = [
                'label' => $label,
                'start' => $position,
                'end' => $end,
            ];

            $offset = $end;
        }

        return $components;
    }

    /**
     * The raw, *unvalidated* payload returned by libpostal — its shape is
     * checked by the caller.
     *
     * @return array<mixed>
     */
    private function requestParse(string $streetAddress): array
    {
        try {
            $response = $this->libpostalClient->request('GET', 'parse', [
                'query' => [
                    'address' => $streetAddress,
                ],
            ]);

            return $response->toArray();

        } catch (HttpClientExceptionInterface | \JsonException $e) {
            $this->logger->warning(
                sprintf('Could not parse address "%s" with libpostal: %s', $streetAddress, $e->getMessage())
            );

            return [];
        }
    }

    /**
     * Keeps everything between the first and the last street-level component,
     * minus any non-street component that happens to sit in between.
     *
     * @param array<int, array{label: string, start: int, end: int}> $components
     */
    private function sliceStreet(string $streetAddress, array $components): string
    {
        $street = array_values(array_filter(
            $components,
            fn(array $component): bool => in_array($component['label'], self::STREET_LABELS, true)
        ));

        if (empty($street)) {
            return '';
        }

        $start = $street[0]['start'];
        $end = $street[count($street) - 1]['end'];

        $parts = [];
        $cursor = $start;

        foreach ($components as $component) {

            if (in_array($component['label'], self::STREET_LABELS, true)) {
                continue;
            }

            if ($component['start'] < $cursor || $component['end'] > $end) {
                continue;
            }

            $parts[] = mb_substr($streetAddress, $cursor, $component['start'] - $cursor);
            $cursor = $component['end'];
        }

        $parts[] = mb_substr($streetAddress, $cursor, $end - $cursor);

        return self::cleanUp(implode(' ', $parts));
    }

    /**
     * @param array<int, array{label: string, start: int, end: int}> $components
     */
    private function componentValue(string $streetAddress, array $components, string $label): ?string
    {
        foreach ($components as $component) {
            if ($component['label'] === $label) {
                return mb_substr($streetAddress, $component['start'], $component['end'] - $component['start']);
            }
        }

        return null;
    }

    /**
     * Fallback used when libpostal can't be reached: cut the address at the
     * first comma-separated chunk that only repeats the postcode and/or the
     * city we already know, and drop everything from there on — that trailing
     * part is administrative ("…, 75011 Paris, France" → "…").
     */
    private function stripKnownComponents(string $streetAddress, ?string $postalCode, ?string $city): string
    {
        $chunks = array_map('trim', explode(',', $streetAddress));

        // Never cut at the first chunk, which holds the street itself.
        for ($i = 1; $i < count($chunks); $i++) {

            $rest = $chunks[$i];

            foreach ([$postalCode, $city] as $known) {
                if (empty(trim((string) $known))) {
                    continue;
                }
                $rest = self::removeInsensitive($rest, trim($known));
            }

            if ($rest === $chunks[$i]) {
                // Neither the postcode nor the city is in there: this chunk is
                // still part of the address.
                continue;
            }

            // The chunk was made of the postcode and/or the city (plus
            // punctuation) only: the address ends right before it.
            if ('' === preg_replace('/[\p{P}\p{Z}\s]+/u', '', $rest)) {
                return self::cleanUp(implode(', ', array_slice($chunks, 0, $i)));
            }
        }

        return self::cleanUp($streetAddress);
    }

    private static function removeInsensitive(string $subject, string $search): string
    {
        $position = mb_stripos($subject, $search);

        if (false === $position) {
            return $subject;
        }

        return mb_substr($subject, 0, $position)
            . mb_substr($subject, $position + mb_strlen($search));
    }

    /**
     * Collapses the whitespace and the separators left behind by the removals.
     */
    private static function cleanUp(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s*,\s*(?:,\s*)+/u', ', ', $value) ?? $value;
        $value = preg_replace('/\s+([,;])/u', '$1', $value) ?? $value;

        return trim($value, " \t\n\r\0\x0B,;-");
    }
}
