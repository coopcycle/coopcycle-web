<?php

declare(strict_types=1);

namespace AppBundle\Serializer;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Service\Subcontracting\TaskImageLinks;
use Carbon\Carbon;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Adds links to the proofs of delivery, so a contractor that missed our
 * events gets them all the same when it asks where its request stands.
 */
class SubcontractRequestNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const ALREADY_CALLED = 'subcontract_request_normalizer_already_called';

    public function __construct(private TaskImageLinks $taskImageLinks)
    {
    }

    public function normalize($object, $format = null, array $context = []): array|bool|string|int|float|null|\ArrayObject
    {
        $context[self::ALREADY_CALLED] = true;

        $data = $this->normalizer->normalize($object, $format, $context);

        if (!is_array($data) || empty($data['tasks'])) {
            return $data;
        }

        $images = [];
        foreach ($object->getDelivery()?->getTasks() ?? [] as $task) {
            if ($task->isCompleted()) {
                $ref = $task->getMetadata()[SubcontractRequest::TASK_REF_METADATA] ?? '';
                $images[$ref] = $this->taskImageLinks->forTask($task, Carbon::now());
            }
        }

        foreach ($data['tasks'] as $i => $task) {
            if (!empty($images[$task['ref']])) {
                $data['tasks'][$i]['images'] = $images[$task['ref']];
            }
        }

        return $data;
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return $data instanceof SubcontractRequest && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        // Not cached: it depends on the context
        return [SubcontractRequest::class => false];
    }
}
