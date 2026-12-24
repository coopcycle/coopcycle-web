<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Task;
use AppBundle\Entity\Zone;
use AppBundle\Utils\PostalCodeFilter;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

/**
 * Sends a delivery to the subcontractor automatically when every criterion
 * that is set matches. An empty criterion matches everything.
 *
 * Zones and postal codes must match every dropoff, pickup postal codes every
 * pickup, weekdays every day a task starts or ends on, so a rule never sends a delivery that is
 * partly outside of what was agreed with the subcontractor.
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
     * @var string[]
     */
    private array $pickupPostalCodes = [];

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
     * @return string[]
     */
    public function getPickupPostalCodes(): array
    {
        return $this->pickupPostalCodes;
    }

    /**
     * @param string[] $pickupPostalCodes
     */
    public function setPickupPostalCodes(array $pickupPostalCodes): self
    {
        $this->pickupPostalCodes = $pickupPostalCodes;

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

    public function matches(Delivery $delivery): bool
    {
        return $this->matchesStore($delivery)
            && $this->matchesPickups(...array_filter($delivery->getTasks(), fn(Task $task) => $task->isPickup()))
            && $this->matchesDropoffs(...array_filter($delivery->getTasks(), fn(Task $task) => $task->isDropoff()))
            && $this->matchesWeekdays(...$delivery->getTasks());
    }

    private function matchesStore(Delivery $delivery): bool
    {
        if ($this->stores->isEmpty()) {
            return true;
        }

        return null !== $delivery->getStore() && $this->stores->contains($delivery->getStore());
    }

    private function matchesPickups(Task ...$pickups): bool
    {
        $postalCodes = new PostalCodeFilter($this->pickupPostalCodes);
        if (!$postalCodes->isEnabled()) {
            return true;
        }

        foreach ($pickups as $pickup) {
            if (!$postalCodes->matches($pickup->getAddress()->getPostalCode())) {
                return false;
            }
        }

        return true;
    }

    private function matchesDropoffs(Task ...$dropoffs): bool
    {
        $zones = $this->zones->toArray();
        $postalCodes = new PostalCodeFilter($this->postalCodes);

        foreach ($dropoffs as $dropoff) {
            $address = $dropoff->getAddress();

            $isInZone = empty($zones)
                || !empty(array_filter($zones, fn(Zone $zone) => $zone->containsAddress($address)));
            $hasPostalCode = !$postalCodes->isEnabled() || $postalCodes->matches($address->getPostalCode());

            if (!$isInZone || !$hasPostalCode) {
                return false;
            }
        }

        return true;
    }

    private function matchesWeekdays(Task ...$tasks): bool
    {
        if (empty($this->weekdays)) {
            return true;
        }

        foreach ($tasks as $task) {
            foreach (array_filter([$task->getAfter(), $task->getBefore()]) as $date) {
                if (!in_array(intval($date->format('N')), $this->weekdays, true)) {
                    return false;
                }
            }
        }

        return true;
    }
}
