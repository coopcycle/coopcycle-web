<?php

namespace AppBundle\Serializer\Json;

use ApiPlatform\Api\IriConverterInterface;
use AppBundle\Sylius\Order\AdjustmentInterface;
use Sylius\Component\Order\Model\OrderItemInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class OrderItemNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private $normalizer;
    private $iriConverter;

    public function __construct(
        NormalizerInterface $normalizer,
        IriConverterInterface $iriConverter)
    {
        $this->normalizer = $normalizer;
        $this->iriConverter = $iriConverter;
    }

    public function normalize($object, $format = null, array $context = array()): array|bool|string|int|float|null|\ArrayObject
    {
        $data = $this->normalizer->normalize($object, $format, $context);

        // Change the shape of the "adjustments" prop

        $adjustments = array_values($data['adjustments']);

        $adjustmentsByType = [];

        $adjustmentTypes = [
            AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT,
            AdjustmentInterface::ORDER_ITEM_PACKAGE_DELIVERY_CALCULATED_ADJUSTMENT,
            AdjustmentInterface::ORDER_ITEM_PACKAGE_DELIVERY_MANUAL_SUPPLEMENT_ADJUSTMENT,
            AdjustmentInterface::REUSABLE_PACKAGING_ADJUSTMENT,
            AdjustmentInterface::TAX_ADJUSTMENT,
        ];

        foreach ($adjustments as $adjustment) {
            if (in_array($adjustment['type'], $adjustmentTypes)) {
                $adjustmentsByType[$adjustment['type']][] = $adjustment;
            }
        }

        foreach ($adjustmentsByType as $adjustmentType => $adjustmentsArray) {
            $adjustmentsByType[$adjustmentType] = array_map(function ($adj) {

                return [
                    'label' => $adj['label'],
                    'amount' => $adj['amount'],
                ];
            }, $adjustmentsArray);
        }

        $data['adjustments'] = $adjustmentsByType;

        $data['name'] = $object->getVariant()->getProduct()->getName();

        $data['variantName'] = $object->getVariant()?->getName();


        $restaurant = $object->getVariant()->getProduct()->getRestaurant();

        if ($restaurant) {
            $data['vendor'] = [
                '@id' => $this->iriConverter->getIriFromResource($restaurant),
                'name' => $restaurant->getName(),
            ];
        } else {
            $data['vendor'] = null;
        }
        $data['player'] = $object->getCustomer();

        return $data;
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return $this->normalizer->supportsNormalization($data, $format) && $data instanceof OrderItemInterface;
    }

    public function denormalize($data, $class, $format = null, array $context = array()): mixed
    {
        return [];
    }

    public function supportsDenormalization($data, $type, $format = null, array $context = []): bool
    {
        return false;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            OrderItemInterface::class => true, // supports*() call result is cached
        ];
    }
}
