<?php

declare(strict_types=1);

namespace AppBundle\Service;

use AppBundle\Entity\Zone;
use ApiPlatform\Api\IriConverterInterface;
use ApiPlatform\Exception\InvalidArgumentException;
use ApiPlatform\Exception\ItemNotFoundException;
use Psr\Log\LoggerInterface;

/**
 * Turns zone IRIs from the config (e.g. "/api/zones/1") into Zone entities,
 * like PackageMappingResolver does for packages.
 *
 * IRIs are used rather than names because a zone can be renamed in the back
 * office, which would silently break the config.
 */
class ZoneResolver
{
    public function __construct(
        private readonly IriConverterInterface $iriConverter,
    ) {}

    /**
     * An IRI that doesn't resolve to a zone is skipped with an error: it
     * changes which deliveries an instance keeps, so it has to be noticed.
     *
     * @param array<int,mixed> $iris From the config, so they are not checked yet
     * @param LoggerInterface $logger Each integration logs on its own channel
     * @param array<string,mixed> $context Added to the errors
     * @return array<int,Zone>
     */
    public function resolve(array $iris, LoggerInterface $logger, array $context = []): array
    {
        $zones = array_map(fn(mixed $iri) => $this->resolveOne($iri, $logger, $context), $iris);

        return array_values(array_filter($zones, fn(?Zone $zone) => !is_null($zone)));
    }

    /**
     * @param array<string,mixed> $context
     */
    private function resolveOne(mixed $iri, LoggerInterface $logger, array $context): ?Zone
    {
        try {
            $zone = is_string($iri) ? $this->iriConverter->getResourceFromIri($iri) : null;
        } catch (InvalidArgumentException|ItemNotFoundException $e) {
            $zone = null;
        }

        if (!$zone instanceof Zone) {
            $logger->error(
                sprintf('Zone IRI "%s" is not a zone, it is ignored', is_string($iri) ? $iri : get_debug_type($iri)),
                $context
            );

            return null;
        }

        return $zone;
    }
}
