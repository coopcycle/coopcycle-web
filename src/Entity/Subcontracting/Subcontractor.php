<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use AppBundle\Api\Dto\SendToSubcontractorInput;
use AppBundle\Api\State\EnabledSubcontractorsProvider;
use AppBundle\Api\State\SendToSubcontractorProcessor;
use AppBundle\Enum\SubcontractingPriceMode;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Gedmo\Timestampable\Traits\Timestampable;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A coop this instance sends deliveries to.
 *
 * The coop on the other side configures us as a Contractor, and gives us a
 * ConnectionCode: the OAuth credentials of an ApiApp with the "subcontracting"
 * scope, and the event secret it signs the events it sends back to us with.
 *
 * Dispatchers see its name, what it is paid and how long it has to answer,
 * to choose who to send a delivery to.
 *
 * @see docs/subcontracting.md
 */
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/subcontracting/subcontractors',
            paginationEnabled: false,
            provider: EnabledSubcontractorsProvider::class,
            security: "is_granted('ROLE_DISPATCHER')",
            openapiContext: ['summary' => 'The subcontractors a delivery can be sent to.'],
        ),
        new Get(
            uriTemplate: '/subcontracting/subcontractors/{id}',
            security: "is_granted('ROLE_DISPATCHER')",
        ),
        new Post(
            uriTemplate: '/subcontracting/subcontractors/{id}/send',
            input: SendToSubcontractorInput::class,
            processor: SendToSubcontractorProcessor::class,
            security: "is_granted('ROLE_DISPATCHER')",
            denormalizationContext: ['groups' => ['subcontractor_send']],
            openapiContext: ['summary' => 'Sends the delivery of the given tasks to this subcontractor.'],
        ),
    ],
    normalizationContext: ['groups' => ['subcontractor']],
)]
class Subcontractor
{
    use Timestampable;

    public const DEFAULT_ACCEPT_TIMEOUT = 30;

    #[Groups(['subcontractor'])]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[Groups(['subcontractor'])]
    private string $name = '';

    // Connection: set from a ConnectionCode, checked by the form that takes it
    private string $baseUrl = '';

    private string $clientId = '';

    private string $clientSecret = '';

    private string $eventSecret;

    #[Groups(['subcontractor'])]
    private SubcontractingPriceMode $priceMode = SubcontractingPriceMode::SHARE;

    /**
     * Whole percents of our price before tax, used when the price mode is SHARE.
     */
    #[Assert\Range(min: 1, max: 100)]
    #[Groups(['subcontractor'])]
    private ?int $sharePercent = null;

    /**
     * Minutes the subcontractor has to answer a request.
     */
    #[Assert\Positive]
    #[Groups(['subcontractor'])]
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

    public function setEventSecret(string $eventSecret): self
    {
        $this->eventSecret = $eventSecret;

        return $this;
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
