<?php

namespace AppBundle\Entity\Sylius;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiFilter;
use AppBundle\Api\Dto\CartItemInput;
use AppBundle\Api\State\DeleteCartItemProcessor;
use AppBundle\Api\State\UpdateCartItemProcessor;
use AppBundle\Entity\ReusablePackaging;
use AppBundle\Sylius\Customer\CustomerInterface;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\Order\OrderItemInterface;
use AppBundle\Sylius\Product\ProductVariantInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Sylius\Component\Order\Model\AdjustmentInterface as BaseAdjustmentInterface;
use Sylius\Component\Order\Model\OrderItem as BaseOrderItem;
use Sylius\Component\Order\Model\OrderItemInterface as BaseOrderItemInterface;

#[ApiResource(
    uriTemplate: '/orders/{order}/items/{id}',
    operations: [
        new Get(
            security: 'is_granted(\'edit\', object.getOrder())',
        ),
        new Delete(
            processor: DeleteCartItemProcessor::class,
            normalizationContext: ['groups' => ['cart']],
            security: 'is_granted(\'edit\', object.getOrder())',
            status: 200,
        ),
        new Put(
            processor: UpdateCartItemProcessor::class,
            input: CartItemInput::class,
            normalizationContext: ['groups' => ['cart']],
            denormalizationContext: ['groups' => ['cart']],
            security: 'is_granted(\'edit\', object.getOrder())',
            validationContext: ['groups' => ['cart']]
        ),
    ],
    uriVariables: [
        'order' => new Link(fromClass: Order::class, toProperty: 'order'),
        'id' => new Link(fromClass: self::class),
    ],
    normalizationContext: ['groups' => ['order']],
)]
class OrderItem extends BaseOrderItem implements OrderItemInterface
{
    /**
     * @var ProductVariantInterface
     */
    protected $variant;

    /**
     * @var CustomerInterface
     */
    protected $customer;

    /**
     * Weight in grams, snapshotted from the variant while the order is still
     * being composed. Option values can be re-weighed at any time, so reading
     * the variant again later would silently restate what was ordered.
     *
     * @var int|null
     */
    protected $weight = null;

    /**
     * {@inheritdoc}
     */
    public function getTaxTotal(): int
    {
        $taxTotal = 0;

        foreach ($this->getAdjustments(AdjustmentInterface::TAX_ADJUSTMENT) as $taxAdjustment) {
            $taxTotal += $taxAdjustment->getAmount();
        }

        return $taxTotal;
    }

    /**
     * {@inheritdoc}
     */
    public function getVariant(): ?ProductVariantInterface
    {
        return $this->variant;
    }

    /**
     * {@inheritdoc}
     */
    public function setVariant(?ProductVariantInterface $variant): void
    {
        $this->variant = $variant;
    }

    public function getWeight(): ?int
    {
        return $this->weight;
    }

    public function setWeight(?int $weight): void
    {
        $this->weight = $weight;
    }

    public function getAdjustmentsSorted(?string $type = null): Collection
    {
        // Make sure adjustments are always in the same order
        // We order them by id asc

        $adjustments = $this->getAdjustments($type);
        $adjustmentsArray = $adjustments->toArray();
        usort($adjustmentsArray, function (BaseAdjustmentInterface $a, BaseAdjustmentInterface $b) {
            return $a->getId() <=> $b->getId();
        });
        return new ArrayCollection($adjustmentsArray);
    }

    /**
     * {@inheritdoc}
     */
    public function equals(BaseOrderItemInterface $item): bool
    {
        return parent::equals($item) || ($item instanceof static && $item->getVariant() === $this->variant && $item->getCustomer() === $this->getCustomer());
    }

    public function getCustomer(): ?CustomerInterface
    {
        return $this->customer;
    }

    public function setCustomer(?CustomerInterface $customer): void
    {
        $this->customer = $customer;
    }

    public function hasOverridenLoopeatQuantityForPackaging(ReusablePackaging $packaging): bool
    {
        $data = $packaging->getData();
        $deliver = $this->getOrder()->getLoopeatDeliver();

        if (isset($deliver[$this->getId()])) {
            foreach ($deliver[$this->getId()] as $format) {
                if ($format['format_id'] === $data['id']) {

                    return true;
                }
            }
        }

        return false;
    }

    public function getOverridenLoopeatQuantityForPackaging(ReusablePackaging $packaging)
    {
        $data = $packaging->getData();
        $deliver = $this->getOrder()->getLoopeatDeliver();

        if (isset($deliver[$this->getId()])) {
            foreach ($deliver[$this->getId()] as $format) {
                if ($format['format_id'] === $data['id']) {

                    return $format['quantity'];
                }
            }
        }
    }
}
