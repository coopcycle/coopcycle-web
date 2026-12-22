<?php

namespace AppBundle\Integration\Zelty;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\ProductOptionValue;
use AppBundle\Integration\Zelty\Dto\ZeltyOptionWebhookPayload;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ZeltyOptionWebhookProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ZeltyActivityRecorder $activityRecorder,
        private readonly ZeltyRestaurantResolver $restaurantResolver,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        if (!$data instanceof ZeltyOptionWebhookPayload) {
            return new JsonResponse(['status' => 'success']);
        }

        // Zelty broadcasts brand-wide; $data->restaurantId is a *Zelty*
        // restaurant id, which is what identifies the shop an event is for.
        $restaurant = $this->restaurantResolver->resolve($data->restaurantId);

        if ($restaurant === null) {
            return new JsonResponse(['status' => 'ignored']);
        }

        match ($data->eventName) {
            'option.update'                    => $this->handleOptionUpdate($data->data['options'] ?? [], $restaurant),
            'option_value.availability_update' => $this->handleAvailabilityUpdate($data->data['options_values_availabilities'] ?? [], $restaurant),
            default                            => null,
        };

        $this->em->flush();

        return new JsonResponse(['status' => 'success']);
    }

    private function handleOptionUpdate(array $options, LocalBusiness $restaurant): void
    {
        foreach ($options as $option) {
            $enabled = !($option['disable'] ?? false);

            foreach ($option['values'] ?? [] as $valueData) {
                if (!isset($valueData['id'])) {
                    continue;
                }

                $value = $this->findOptionValue((string) $valueData['id'], $restaurant);
                if ($value === null) {
                    continue;
                }

                $value->setEnabled($enabled);

                // Guarded: "no price in the payload" must not reprice the
                // choice to zero, which is what an unconditional cast did.
                if (isset($valueData['price'])) {
                    $value->setPrice((int) $valueData['price']);
                }

                $this->recordEvent(ZeltyActivityRecorder::OPTION_VALUE_UPDATED, $value, [
                    'enabled' => $enabled,
                    'price'   => $value->getPrice(),
                ]);
            }
        }
    }

    private function handleAvailabilityUpdate(array $items, LocalBusiness $restaurant): void
    {
        foreach ($items as $item) {
            if (!isset($item['id_dish_option_value'])) {
                continue;
            }

            $value = $this->findOptionValue((string) $item['id_dish_option_value'], $restaurant);
            if ($value === null) {
                continue;
            }

            $inStock = !($item['outofstock'] ?? false);
            $value->setEnabled($inStock);
            $this->recordEvent(
                $inStock ? ZeltyActivityRecorder::OPTION_VALUE_IN_STOCK : ZeltyActivityRecorder::OPTION_VALUE_OUT_OF_STOCK,
                $value
            );
        }
    }

    /**
     * Find the option value a webhook is about, within one shop.
     *
     * ZeltyOptionMapper codes a value "{zeltyValueId}_{coopcycleRestaurantId}"
     * and stores the same id as metadata.zelty_id, where zeltyValueId is
     * verbatim whatever the catalog sent. That is "ZOV1211700" in the live
     * catalogs but a bare "9011" elsewhere, so neither form can be assumed.
     *
     * This used to be built as sprintf('%d_%d', $id, $zeltyRestaurantId):
     * "%d" on a "ZOV…" string yields 0, and the suffix was Zelty's restaurant
     * id rather than ours, so the lookup could never match and option
     * webhooks had no effect at all.
     *
     * Every id form is therefore tried — as sent, and with the ZOV prefix
     * added or removed — against both the code and the stored zelty ids.
     * Scoped through the value's own option to the shop in every case.
     */
    private function findOptionValue(string $zeltyValueId, LocalBusiness $restaurant): ?ProductOptionValue
    {
        $ids = [$zeltyValueId];

        if (str_starts_with($zeltyValueId, 'ZOV')) {
            $ids[] = substr($zeltyValueId, 3);
        } else {
            $ids[] = 'ZOV' . $zeltyValueId;
        }

        $codes = array_map(
            fn (string $id): string => sprintf('%s_%d', $id, $restaurant->getId()),
            $ids
        );

        return $this->em->getRepository(ProductOptionValue::class)
            ->createQueryBuilder('v')
            ->join('v.option', 'o')
            ->where('o.restaurant = :restaurant')
            ->andWhere(
                'v.code IN (:codes)'
                . " OR JSON_GET_FIELD_AS_TEXT(v.metadata, 'zelty_id') IN (:ids)"
                . " OR JSON_GET_FIELD_AS_TEXT(v.metadata, 'zelty_internal_id') IN (:ids)"
            )
            ->setParameter('restaurant', $restaurant)
            ->setParameter('codes', $codes)
            ->setParameter('ids', $ids)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function recordEvent(string $type, ProductOptionValue $value, array $params = []): void
    {
        $this->activityRecorder->setRestaurantId($value->getOption()?->getRestaurant()?->getId());
        $this->activityRecorder->record($type, array_merge([
            'name'   => $value->getValue(),
            'option' => $value->getOption()?->getName(),
        ], $params));
    }
}
