<?php

declare(strict_types=1);

namespace AppBundle\Api\Dto;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A delivery sent by a contractor coop, see "A → B endpoints" in docs/subcontracting.md.
 *
 * Tasks are kept as arrays: they are stored as received, and the delivery
 * is created from them when the request is accepted, possibly much later.
 */
final class SubcontractRequestInput
{
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $remoteId = '';

    /**
     * @var string[]
     */
    #[Assert\Count(min: 1)]
    #[Assert\All([new Assert\Type('string'), new Assert\NotBlank()])]
    public array $chain = [];

    /**
     * In cents, before tax. Null when we price the delivery ourselves.
     */
    #[Assert\PositiveOrZero]
    public ?int $price = null;

    #[Assert\NotBlank]
    #[Assert\Currency]
    public string $currency = '';

    #[Assert\NotNull]
    public ?\DateTimeImmutable $expiresAt = null;

    /**
     * The contractor's order number, for our invoices.
     */
    #[Assert\Length(max: 255)]
    public ?string $orderNumber = null;

    /**
     * The reference of the delivery in the system it came from (a carrier, RDC…).
     */
    #[Assert\Length(max: 255)]
    public ?string $externalReference = null;

    #[Assert\Count(min: 2)]
    #[Assert\All([
        new Assert\Collection(
            fields: [
                'ref' => [new Assert\NotBlank(), new Assert\Type('string')],
                'type' => new Assert\Choice(['PICKUP', 'DROPOFF']),
                'address' => new Assert\Collection(
                    fields: [
                        'streetAddress' => [new Assert\NotBlank(), new Assert\Type('string')],
                        'geo' => new Assert\Collection(
                            fields: [
                                'latitude' => [new Assert\NotNull(), new Assert\Type('numeric')],
                                'longitude' => [new Assert\NotNull(), new Assert\Type('numeric')],
                            ],
                        ),
                    ],
                    allowExtraFields: true,
                ),
                'after' => new Assert\Optional([new Assert\DateTime(format: \DateTimeInterface::ATOM)]),
                'before' => [new Assert\NotBlank(), new Assert\DateTime(format: \DateTimeInterface::ATOM)],
                'packages' => new Assert\Optional([
                    new Assert\All([
                        new Assert\Collection(
                            fields: [
                                'name' => [new Assert\NotBlank(), new Assert\Type('string')],
                                'quantity' => [new Assert\NotNull(), new Assert\Type('integer'), new Assert\Positive()],
                            ],
                        ),
                    ]),
                ]),
                'weight' => new Assert\Optional([new Assert\Type('integer'), new Assert\PositiveOrZero()]),
                'barcodes' => new Assert\Optional([
                    new Assert\Type('array'),
                    new Assert\All([new Assert\NotBlank(), new Assert\Type('string'), new Assert\Length(max: 255)]),
                ]),
            ],
            allowExtraFields: true,
        ),
    ])]
    public array $tasks = [];

    /**
     * Same shape as any delivery: the first task is a pickup, the last one a dropoff.
     */
    #[Assert\Callback]
    public function validateTaskOrder(ExecutionContextInterface $context): void
    {
        $types = array_map(fn(mixed $task) => is_array($task) ? ($task['type'] ?? null) : null, $this->tasks);

        if (count($types) < 2 || 'PICKUP' !== reset($types) || 'DROPOFF' !== end($types)) {
            $context->buildViolation('The first task must be a pickup, and the last one a dropoff.')
                ->atPath('tasks')
                ->addViolation();
        }
    }

    /**
     * The snapshot stored on the request.
     */
    public function toPayload(): array
    {
        return [
            'remoteId' => $this->remoteId,
            'chain' => $this->chain,
            'price' => $this->price,
            'currency' => $this->currency,
            'expiresAt' => $this->expiresAt?->format(\DateTimeInterface::ATOM),
            'orderNumber' => $this->orderNumber,
            'externalReference' => $this->externalReference,
            'tasks' => $this->tasks,
        ];
    }
}
