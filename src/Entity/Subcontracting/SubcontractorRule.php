<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Store;
use AppBundle\Entity\Zone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

/**
 * Sends a delivery to the subcontractor automatically when every criterion
 * that is set matches. An empty criterion matches everything.
 */
class SubcontractorRule
{
    private ?int $id = null;

    private ?Subcontractor $subcontractor = null;

    /**
     * @var Collection<int,Store>
     */
    private Collection $stores;

    /**
     * @var Collection<int,Zone>
     */
    private Collection $zones;

    /**
     * @var string[]
     */
    private array $postalCodes = [];

    /**
     * ISO-8601 days of the week (1 = Monday) the rule applies on.
     *
     * @var int[]
     */
    private array $weekdays = [];

    public function __construct()
    {
        $this->stores = new ArrayCollection();
        $this->zones = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubcontractor(): ?Subcontractor
    {
        return $this->subcontractor;
    }

    public function setSubcontractor(Subcontractor $subcontractor): self
    {
        $this->subcontractor = $subcontractor;

        return $this;
    }

    /**
     * @return Collection<int,Store>
     */
    public function getStores(): Collection
    {
        return $this->stores;
    }

    /**
     * @param iterable<Store> $stores
     */
    public function setStores(iterable $stores): self
    {
        $this->stores = new ArrayCollection([...$stores]);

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

    /**
     * @return int[]
     */
    public function getWeekdays(): array
    {
        return $this->weekdays;
    }

    /**
     * @param int[] $weekdays
     */
    public function setWeekdays(array $weekdays): self
    {
        $this->weekdays = $weekdays;

        return $this;
    }
}
