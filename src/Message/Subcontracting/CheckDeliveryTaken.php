<?php

declare(strict_types=1);

namespace AppBundle\Message\Subcontracting;

/**
 * On a central node: makes sure that a delivery no subcontractor does is
 * signalled to our dispatchers, and no longer is once somebody does it.
 */
class CheckDeliveryTaken
{
    /**
     * @param string|null $reason translation key of why nobody does it
     * @param array<string, string|null> $parameters of the translation
     */
    public function __construct(
        private int $deliveryId,
        private ?string $reason = null,
        private array $parameters = [],
    ) {
    }

    public function getDeliveryId(): int
    {
        return $this->deliveryId;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * @return array<string, string|null>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }
}
