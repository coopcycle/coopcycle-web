<?php

namespace AppBundle\Address;

/**
 * The result of splitting a one-line, "formatted" address (the kind
 * AppBundle\Service\Geocoder stores in Address::$streetAddress) into its
 * street-level part and the administrative components that follow it.
 */
final class ParsedAddress
{
    public function __construct(
        /**
         * The street-level part only ("64 Rue Alexandre Dumas"), with the
         * original casing and punctuation preserved.
         */
        public readonly string $streetAddress,
        public readonly ?string $postalCode = null,
        public readonly ?string $city = null,
    ) {
    }
}
