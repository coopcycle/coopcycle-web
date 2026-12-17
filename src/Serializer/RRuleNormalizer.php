<?php

namespace AppBundle\Serializer;

use Recurr\Rule;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

class RRuleNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private $normalizer;

    public function __construct(ObjectNormalizer $normalizer)
    {
        $this->normalizer = $normalizer;
    }

    public function normalize($object, $format = null, array $context = array()): array|bool|string|int|float|null|\ArrayObject
    {
        return $object->getString();
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return $this->normalizer->supportsNormalization($data, $format) && $data instanceof Rule;
    }

    public function denormalize($data, $class, $format = null, array $context = array()): mixed
    {
        return new Rule($data);
    }

    public function supportsDenormalization($data, $type, $format = null, array $context = []): bool
    {
        return $type === Rule::class && \is_string($data);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            Rule::class => true, // supports*() call result is cached
        ];
    }
}
