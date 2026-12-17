<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Entity\Sylius\Customer;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Utils\OrderTimelineCalculator;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class ZeltyOrderNormalizer implements NormalizerInterface
{
    public function __construct(
        private readonly OrderTimelineCalculator $timelineCalculator,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function normalize(mixed $object, ?string $format = null, array $context = []): array
    {
        /** @var OrderInterface $order */
        $order = $object;

        $items = $this->normalizeItems($order);
        $total = $order->getItemsTotal() + $this->deliveryFee($order);

        $this->checkTotalMatchesItems($order, $items, $total);

        $payload = [
            'remote_id'        => (string) $order->getId(),
            'display_id'       => substr($order->getNumber(), 0, 10),
            'fulfillment_type' => 'deliver_by_partner',
            'mode'             => 'delivery',
            'source'           => 'web',
            'due_date'         => $this->dueDate($order)?->format(\DateTime::ATOM),
            'customer'         => $this->normalizeCustomer($order),
            'address'          => $this->normalizeAddress($order),
            'items'            => $items,
            'total'            => $total,
        ];

        if ($order->getNotes() !== null) {
            $payload['comment'] = substr($order->getNotes(), 0, 256);
        }

        return $payload;
    }

    /**
     * When the order is pushed, Zelty reads due_date as the time the courier
     * comes for the bag; leaving it out means "as soon as possible", so a
     * missing value quietly turns a scheduled order into an immediate one.
     *
     * The expected pickup time lives on the order's timeline, which is not
     * always readable here: the push runs in a worker that re-loads the order
     * from the database, and the timeline is written by the web request that
     * created the order. Rather than depend on that ordering, recompute it —
     * OrderTimelineCalculator derives the time from the order's shipping time
     * range, which is committed well before the order is pushed, and it lands
     * on the same value the timeline holds.
     */
    private function dueDate(OrderInterface $order): ?\DateTimeInterface
    {
        $pickupExpectedAt = $order->getPickupExpectedAt();

        if ($pickupExpectedAt !== null) {
            return $pickupExpectedAt;
        }

        if ($order->getShippingTimeRange() === null) {
            $this->logger?->warning('Zelty order has no expected pickup time: Zelty will schedule it as soon as possible', [
                'order_id' => $order->getId(),
            ]);

            return null;
        }

        return $this->timelineCalculator->calculate($order)->getPickupExpectedAt();
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof OrderInterface;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [OrderInterface::class => true];
    }

    private function normalizeCustomer(OrderInterface $order): ?array
    {
        /** @var Customer|null $customer */
        $customer = $order->getCustomer();
        if ($customer === null) {
            return null;
        }

        [$fname, $name] = $this->resolveCustomerName($customer);

        return [
            'remote_id' => (string) $customer->getId(),
            'fname'     => $fname,
            'name'      => $name,
            'mail'      => $customer->getEmail(),
            'phone'     => $customer->getTelephone(),
        ];
    }

    /**
     * Zelty rejects the whole order push unless at least one of
     * customer.fname/name/company is non-empty. A customer who signed up
     * through the web (rather than the mobile app) never has firstName/
     * lastName captured in the first place — the web registration form only
     * collects email/username/password, and the profile form's fullName is
     * optional — so this is reached in production, not just a theoretical
     * edge case.
     *
     * Falling back to the email's local part keeps the order flowing
     * instead of failing outright; it's a stand-in for a real identity, not
     * a fix for the missing name itself.
     */
    private function resolveCustomerName(Customer $customer): array
    {
        $fname = $customer->getFirstName();
        $name = $customer->getLastName();

        if (!empty($fname) || !empty($name)) {
            return [$fname, $name];
        }

        $email = $customer->getEmail();
        $localPart = $email ? strstr($email, '@', true) : false;

        return [$localPart !== false && $localPart !== '' ? $localPart : 'Client', null];
    }

    private function normalizeAddress(OrderInterface $order): ?array
    {
        $address = $order->getShippingAddress();
        if ($address === null) {
            return null;
        }

        return [
            'name'     => $address->getName() ?: $address->getContactName() ?: $address->getStreetAddress(),
            'street'   => $address->getStreetAddress(),
            'zip_code' => $address->getPostalCode(),
            'city'     => $address->getAddressLocality(),
        ];
    }

    /**
     * Zelty recomputes the order total from the item prices alone and rejects the
     * push when it disagrees with ours. Catching that here names the culprit,
     * instead of leaving only Zelty's "Does not match calculated total".
     */
    private function checkTotalMatchesItems(OrderInterface $order, array $items, int $total): void
    {
        $itemsTotal = array_sum(array_column($items, 'price'));

        if ($itemsTotal === $total) {
            return;
        }

        $this->logger?->error('Zelty order payload is inconsistent: Zelty will reject it', [
            'order_id'           => $order->getId(),
            'declared_total'     => $total,
            'sum_of_item_prices' => $itemsTotal,
            'difference'         => $total - $itemsTotal,
        ]);
    }

    private function normalizeItems(OrderInterface $order): array
    {
        $items = [];

        foreach ($order->getItems() as $item) {
            $variant = $item->getVariant();
            $product = $variant?->getProduct();
            $isMenu  = str_starts_with($product?->getZeltyId() ?? '', 'ZM');

            $entry = [
                'id'        => (int) $product?->getZeltyInternalId(),
                'remote_id' => $variant?->getCode(),
                'type'      => $isMenu ? 'menu' : 'dish',
                'price'     => $this->unitPrice($item),
            ];

            if ($variant !== null) {
                if ($isMenu) {
                    $dishes = $this->normalizeMenuDishes($variant);
                    if ($dishes) {
                        $entry['dishes'] = $dishes;
                    }
                } else {
                    $modifiers = $this->normalizeModifiers($variant);
                    if ($modifiers) {
                        $entry['modifiers'] = $modifiers;
                    }
                }
            }

            for ($i = 0; $i < $item->getQuantity(); $i++) {
                $items[] = $entry;
            }
        }

        $deliveryDishId = $order->getRestaurant()?->getZeltyDeliveryFeeDishId();
        $deliveryFee    = $this->deliveryFee($order);

        if ($deliveryFee > 0) {
            // Zelty recomputes the total from the item prices. Leaving the fee
            // line out while still declaring it in total() produces a payload
            // Zelty is certain to refuse, so refuse to build it here instead:
            // failing loudly beats pushing something known to be unacceptable.
            if ($deliveryDishId === null) {
                throw new \LogicException(sprintf(
                    'Zelty order %d has a delivery fee but its restaurant has no delivery fee dish configured',
                    $order->getId()
                ));
            }

            $items[] = [
                'id'    => $deliveryDishId,
                'type'  => 'dish',
                'price' => $deliveryFee,
            ];
        }

        return $items;
    }

    /**
     * Paid options are not part of the variant price: OrderOptionsProcessor books
     * them as per-item "menu_item_modifier" adjustments, which is why they show up
     * in getItemsTotal() but not in getUnitPrice(). Zelty ignores modifiers[].price
     * when it totals an order, so the surcharge has to be folded in here.
     */
    private function unitPrice(mixed $item): int
    {
        $quantity = max(1, $item->getQuantity());
        $modifiers = $item->getAdjustmentsTotal(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT);

        // The adjustment is booked for the whole line, and is a per-unit amount
        // multiplied by the quantity, so this division is exact.
        return $item->getUnitPrice() + intdiv($modifiers, $quantity);
    }

    private function deliveryFee(OrderInterface $order): int
    {
        return $order->getAdjustmentsTotal(AdjustmentInterface::DELIVERY_ADJUSTMENT);
    }

    private function normalizeMenuDishes(mixed $variant): array
    {
        $dishes = [];
        foreach ($variant->getOptionValues() as $optionValue) {
            $zeltyId = $optionValue->getZeltyId();
            if (!str_starts_with($zeltyId ?? '', 'ZD')) {
                continue;
            }
            $dishes[] = [
                'id_part' => (int) str_replace('ZMP', '', $optionValue->getOption()->getCode()),
                'id'      => (int) str_replace('ZD', '', $zeltyId),
            ];
        }
        return $dishes;
    }

    private function normalizeModifiers(mixed $variant): array
    {
        $modifiers = [];
        foreach ($variant->getOptionValues() as $optionValue) {
            if (!$optionValue->getZeltyInternalId()) {
                continue;
            }
            $optionCode = $optionValue->getOption()?->getCode() ?? '';
            $modifiers[] = [
                'option_id'       => $this->extractOptionId($optionCode),
                'option_value_id' => (int) $optionValue->getZeltyInternalId(),
                'quantity'        => 1,
                'price'           => $optionValue->getPrice() ?? 0,
            ];
        }
        return $modifiers;
    }

    private function extractOptionId(string $optionCode): int
    {
        // Code format: ZO{zeltyOptionId}_{restaurantId}
        if (preg_match('/^ZO(\d+)_\d+$/', $optionCode, $matches)) {
            return (int) $matches[1];
        }
        return 0;
    }
}
