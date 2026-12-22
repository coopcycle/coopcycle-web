<?php

namespace AppBundle\Integration\Zelty\Dto;

class ZeltyMenuPart
{
    /**
     * $minChoices / $maxChoices default to a mandatory single pick, which is
     * what a part means when Zelty sends no range at all — and what the
     * importer assumed for every part before it started reading them.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $internalId = null,
        public readonly ?string $name = null,
        public readonly array $dishIds = [],
        public readonly int $minChoices = 1,
        public readonly int $maxChoices = 1,
        public readonly bool $disabled = false,
        public readonly ?ZeltyPrice $price = null,
    ) {}
}
