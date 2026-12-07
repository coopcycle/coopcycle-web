<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Entity\ClosingRule;
use AppBundle\Entity\Store;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Gedmo\Timestampable\Traits\Timestampable;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A coop that sends deliveries to this instance.
 *
 * It is attached to the store created for that coop: deliveries we accept
 * from it belong to that store, are priced with its pricing rules and appear
 * in its invoicing export. The coop calls us with an ApiApp of that store
 * (scope "subcontracting"), and gives us the secret we sign our events with.
 *
 * @see docs/subcontracting.md
 */
#[UniqueEntity(fields: ['store'], message: 'subcontracting.contractor.store.unique')]
class Contractor
{
    use Timestampable;

    public const EVENTS_PATH = '/api/subcontracting/events';

    private ?int $id = null;

    #[Assert\NotNull]
    private ?Store $store = null;

    #[Assert\NotBlank]
    #[Assert\Url]
    private string $baseUrl = '';

    #[Assert\NotBlank]
    private string $eventSecret = '';

    /**
     * ISO-8601 days of the week (1 = Monday) we don't take requests on.
     *
     * @var int[]
     */
    private array $closedWeekdays = [];

    /**
     * Periods we don't take requests in (holidays).
     *
     * @var Collection<int,ClosingRule>
     */
    private Collection $closingRules;

    /**
     * @var Collection<int,AcceptanceRule>
     */
    private Collection $acceptanceRules;

    private bool $enabled = true;

    public function __construct()
    {
        $this->closingRules = new ArrayCollection();
        $this->acceptanceRules = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStore(): ?Store
    {
        return $this->store;
    }

    public function setStore(Store $store): self
    {
        $this->store = $store;

        return $this;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function setBaseUrl(string $baseUrl): self
    {
        $this->baseUrl = rtrim($baseUrl, '/');

        return $this;
    }

    public function getHost(): string
    {
        $host = parse_url($this->baseUrl, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    public function getEventsUrl(): string
    {
        return $this->baseUrl . self::EVENTS_PATH;
    }

    public function getEventSecret(): string
    {
        return $this->eventSecret;
    }

    public function setEventSecret(string $eventSecret): self
    {
        $this->eventSecret = $eventSecret;

        return $this;
    }

    /**
     * @return int[]
     */
    public function getClosedWeekdays(): array
    {
        return $this->closedWeekdays;
    }

    /**
     * @param int[] $closedWeekdays
     */
    public function setClosedWeekdays(array $closedWeekdays): self
    {
        $this->closedWeekdays = $closedWeekdays;

        return $this;
    }

    /**
     * @return Collection<int,ClosingRule>
     */
    public function getClosingRules(): Collection
    {
        return $this->closingRules;
    }

    public function addClosingRule(ClosingRule $closingRule): void
    {
        if ($this->closingRules->contains($closingRule)) {
            return;
        }

        $this->closingRules->add($closingRule);
    }

    public function removeClosingRule(ClosingRule $closingRule): void
    {
        $this->closingRules->removeElement($closingRule);
    }

    /**
     * @return Collection<int,AcceptanceRule>
     */
    public function getAcceptanceRules(): Collection
    {
        return $this->acceptanceRules;
    }

    public function addAcceptanceRule(AcceptanceRule $rule): void
    {
        if ($this->acceptanceRules->contains($rule)) {
            return;
        }

        $rule->setContractor($this);
        $this->acceptanceRules->add($rule);
    }

    public function removeAcceptanceRule(AcceptanceRule $rule): void
    {
        $this->acceptanceRules->removeElement($rule);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }
}
