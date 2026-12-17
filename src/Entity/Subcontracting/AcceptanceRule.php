<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Task;
use AppBundle\Entity\Zone;
use AppBundle\Utils\PostalCodeFilter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

/**
 * Accepts a request from the contractor automatically when every criterion
 * that is set matches the request's dropoffs. An empty criterion matches
 * everything.
 */
class AcceptanceRule
{
    private ?int $id = null;

    private ?Contractor $contractor = null;

    /**
     * @var Collection<int,Zone>
     */
    private Collection $zones;

    /**
     * @var string[]
     */
    private array $postalCodes = [];

    public function __construct()
    {
        $this->zones = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContractor(): ?Contractor
    {
        return $this->contractor;
    }

    public function setContractor(Contractor $contractor): self
    {
        $this->contractor = $contractor;

        return $this;
    }

    /**
     * @return Collection<int,Zone>
     */
    public function getZones(): Collection
    {
        return $this->zones;
    }

    /**
     * @param iterable<Zone> $zones
     */
    public function setZones(iterable $zones): self
    {
        $this->zones = new ArrayCollection([...$zones]);

        return $this;
    }

    /**
     * @return string[]
     */
    public function getPostalCodes(): array
    {
        return $this->postalCodes;
    }

    /**
     * @param string[] $postalCodes
     */
    public function setPostalCodes(array $postalCodes): self
    {
        $this->postalCodes = $postalCodes;

        return $this;
    }

    public function matches(Task $dropoff): bool
    {
        $address = $dropoff->getAddress();

        $zones = $this->zones->toArray();
        $isInZone = empty($zones)
            || !empty(array_filter($zones, fn(Zone $zone) => $zone->containsAddress($address)));

        $postalCodes = new PostalCodeFilter($this->postalCodes);
        $hasPostalCode = !$postalCodes->isEnabled() || $postalCodes->matches($address->getPostalCode());

        return $isInZone && $hasPostalCode;
    }
}
