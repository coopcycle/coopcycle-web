<?php

namespace AppBundle\Integration\Zelty;

/**
 * The catalog is internally inconsistent in a way that would price orders
 * wrongly, so the import is refused rather than applied.
 */
class ZeltyCatalogMisconfiguredException extends \RuntimeException
{
}
