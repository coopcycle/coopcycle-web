<?php

namespace AppBundle\Serializer;

use AppBundle\Api\Resource\UrbantzWebhook;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

class UrbantzOrderNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public function normalize($object, $format = null, array $context = array()): array|bool|string|int|float|null|\ArrayObject
    {
        return [];
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return false;
    }

    public function denormalize($data, $class, $format = null, array $context = array()): mixed
    {
        $object = $context[AbstractNormalizer::OBJECT_TO_POPULATE];

        $object->tasks = $data;

        return $object;
    }

    public function supportsDenormalization($data, $type, $format = null, array $context = []): bool
    {
        return $type === UrbantzWebhook::class;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            UrbantzWebhook::class => true, // supports*() call result is cached
        ];
    }
}
