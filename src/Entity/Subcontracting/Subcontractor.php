<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Enum\SubcontractingPriceMode;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Gedmo\Timestampable\Traits\Timestampable;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A coop this instance sends deliveries to.
 *
 * The coop on the other side configures us as a Contractor, and gives us the
 * OAuth credentials of an ApiApp with the "subcontracting" scope. We give it
 * the event secret, which it uses to sign the events it sends back to us.
 *
 * @see docs/subcontracting.md
 */
class Subcontractor
{
    use Timestampable;

    public const DEFAULT_ACCEPT_TIMEOUT = 30;

    private ?int $id = null;

    #[Assert\NotBlank]
    private string $name = '';

    #[Assert\NotBlank]
    #[Assert\Url]
    private string $baseUrl = '';

    #[Assert\NotBlank]
    private string $clientId = '';

    #[Assert\NotBlank]
    private string $clientSecret = '';

    private string $eventSecret;

    private SubcontractingPriceMode $priceMode = SubcontractingPriceMode::SHARE;

    /**
     * Whole percents of our price before tax, used when the price mode is SHARE.
     */
    #[Assert\Range(min: 1, max: 100)]
    private ?int $sharePercent = null;

    /**
     * Minutes the subcontractor has to answer a request.
     */
    #[Assert\Positive]
    private int $acceptTimeout = self::DEFAULT_ACCEPT_TIMEOUT;

    private bool $enabled = true;

    /**
     * @var Collection<int,SubcontractorRule>
     */
    private Collection $rules;

    public function __construct()
    {
        $this->eventSecret = bin2hex(random_bytes(32));
        $this->rules = new ArrayCollection();
    }

    #[Assert\Callback]
    public function validateSharePercent(ExecutionContextInterface $context): void
    {
        if ($this->priceMode !== SubcontractingPriceMode::SHARE || !is_null($this->sharePercent)) {
            return;
        }

        $context->buildViolation('subcontracting.share_percent.required')
            ->atPath('sharePercent')
            ->addViolation();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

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

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function setClientId(string $clientId): self
    {
        $this->clientId = $clientId;

        return $this;
    }

    public function getClientSecret(): string
    {
        return $this->clientSecret;
    }

    public function setClientSecret(string $clientSecret): self
    {
        $this->clientSecret = $clientSecret;

        return $this;
    }

    public function getEventSecret(): string
    {
        return $this->eventSecret;
    }

    public function getPriceMode(): SubcontractingPriceMode
    {
        return $this->priceMode;
    }

    public function setPriceMode(SubcontractingPriceMode $priceMode): self
    {
        $this->priceMode = $priceMode;

        return $this;
    }

    public function getSharePercent(): ?int
    {
        return $this->sharePercent;
    }

    public function setSharePercent(?int $sharePercent): self
    {
        $this->sharePercent = $sharePercent;

        return $this;
    }

    public function getAcceptTimeout(): int
    {
        return $this->acceptTimeout;
    }

    public function setAcceptTimeout(int $acceptTimeout): self
    {
        $this->acceptTimeout = $acceptTimeout;

        return $this;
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

    /**
     * @return Collection<int,SubcontractorRule>
     */
    public function getRules(): Collection
    {
        return $this->rules;
    }

    public function addRule(SubcontractorRule $rule): void
    {
        if ($this->rules->contains($rule)) {
            return;
        }

        $rule->setSubcontractor($this);
        $this->rules->add($rule);
    }

    public function removeRule(SubcontractorRule $rule): void
    {
        $this->rules->removeElement($rule);
    }
}
