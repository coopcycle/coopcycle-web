<?php

namespace AppBundle\Serializer;

use ApiPlatform\JsonLd\Serializer\ItemNormalizer;
use AppBundle\Entity\Incident\IncidentImage;
use AppBundle\Entity\TaskImage;
use League\Flysystem\FileNotFoundException;
use Imagine\Exception\RuntimeException as ImagineRuntimeException;
use League\Flysystem\FilesystemException;
use Liip\ImagineBundle\Exception\Binary\Loader\NotLoadableException;
use Liip\ImagineBundle\Exception\LogicException as LiipLogicException;
use Liip\ImagineBundle\Service\FilterService;
use Symfony\Component\Serializer\Exception\LogicException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Vich\UploaderBundle\Templating\Helper\UploaderHelperInterface;

class TaskOrIncidentImageNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private $normalizer;
    private $uploaderHelper;
    private $imagineFilter;

    public function __construct(
        ItemNormalizer $normalizer,
        UploaderHelperInterface $uploaderHelper,
        FilterService $imagineFilter)
    {
        $this->normalizer = $normalizer;
        $this->uploaderHelper = $uploaderHelper;
        $this->imagineFilter = $imagineFilter;
    }

    public function normalize($object, $format = null, array $context = array()): array|bool|string|int|float|null|\ArrayObject
    {
        $data =  $this->normalizer->normalize($object, $format, $context);

        try {

            $filterName = $object instanceof IncidentImage ? 'incident_image_thumbnail' : 'task_image_thumbnail';

            $imagePath = $this->uploaderHelper->asset($object, 'file');
            $data['thumbnail'] = $this->imagineFilter->getUrlOfFilteredImage($imagePath, $filterName);
        } catch (NotLoadableException | FilesystemException | ImagineRuntimeException | LiipLogicException $e) {
            return $data;
        }

        return $data;
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return $this->normalizer->supportsNormalization($data, $format)
            && ($data instanceof TaskImage || $data instanceof IncidentImage);
    }

    public function denormalize($data, $class, $format = null, array $context = array()): mixed
    {
        throw new LogicException();
    }

    public function supportsDenormalization($data, $type, $format = null, array $context = []): bool
    {
        return false;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            TaskImage::class => true, // supports*() call result is cached
            IncidentImage::class => true,
        ];
    }
}
