<?php

namespace AppBundle\Serializer;

use ApiPlatform\JsonLd\Serializer\ItemNormalizer;
use AppBundle\Entity\ClosingRule;
use AppBundle\Utils\OpeningHoursSpecification;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class ClosingRuleNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private $normalizer;

    public function __construct(ItemNormalizer $normalizer)
    {
        $this->normalizer = $normalizer;
    }

    public function normalize($object, $format = null, array $context = array()): array|bool|string|int|float|null|\ArrayObject
    {
        $data =  $this->normalizer->normalize($object, $format, $context);

        unset(
            $data['startDate'],
            $data['endDate']
        );

        return array_merge($data, OpeningHoursSpecification::fromClosingRule($object)->jsonSerialize());
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return $this->normalizer->supportsNormalization($data, $format) && $data instanceof ClosingRule;
    }

    public function denormalize($data, $class, $format = null, array $context = array()): mixed
    {
        return $this->normalizer->denormalize($data, $class, $format, $context);
    }

    public function supportsDenormalization($data, $type, $format = null, array $context = []): bool
    {
        return $this->normalizer->supportsDenormalization($data, $type, $format) && $type === ClosingRule::class;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            ClosingRule::class => true, // supports*() call result is cached
        ];
    }
}
