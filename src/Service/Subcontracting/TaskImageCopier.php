<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Enum\TaskImageType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Copies the proofs of delivery a subcontractor sent links to, as our own task images.
 *
 * The links expire, and our clients may ask for a proof weeks later:
 * we keep a copy instead of relying on the subcontractor.
 * Only links to the subcontractor's own instance are followed.
 *
 * Every event about a task links all of its images, so the ones we already
 * have are skipped, and one we failed to copy gets another chance.
 */
class TaskImageCopier
{
    /**
     * The images already copied to the task, as "host/id"
     */
    public const COPIED_METADATA = 'subcontractor_images';

    public function __construct(
        private HttpClientInterface $client,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @param array<int,array<string,mixed>> $images as received, see TaskImageLinks::forTask()
     */
    public function copy(Task $task, Subcontractor $subcontractor, array $images): void
    {
        $copied = $task->getMetadata()[self::COPIED_METADATA] ?? [];

        foreach ($images as $image) {
            if (!isset($image['id'], $image['url'])) {
                continue;
            }

            $key = sprintf('%s/%s', $subcontractor->getHost(), $image['id']);
            if (in_array($key, $copied, true)) {
                continue;
            }

            if ($this->copyOne($task, $subcontractor, $image['url'], TaskImageType::tryFrom($image['type'] ?? ''))) {
                $copied[] = $key;
                $task->setMetadata(self::COPIED_METADATA, $copied);
            }
        }
    }

    private function copyOne(Task $task, Subcontractor $subcontractor, string $url, ?TaskImageType $type): bool
    {
        $logContext = [
            'subcontractor' => $subcontractor->getHost(),
            'task_id' => $task->getId(),
            'url' => $url,
        ];

        if (parse_url($url, PHP_URL_HOST) !== $subcontractor->getHost()) {
            $this->subcontractingLogger->warning('Image link not on the subcontractor\'s instance, not copied', $logContext);

            return false;
        }

        try {
            $response = $this->client->request('GET', $url, ['timeout' => 10]);
            $content = $response->getContent();
            $contentType = $response->getHeaders()['content-type'][0] ?? '';
        } catch (ExceptionInterface $e) {
            // The task is done all the same: a missing proof is not worth blocking it
            $this->subcontractingLogger->error(sprintf('Could not copy image: %s', $e->getMessage()), $logContext);

            return false;
        }

        $filename = sprintf('%s.%s', uniqid('subcontract_', true), $this->getExtension($contentType));
        $path = sprintf('%s/%s', sys_get_temp_dir(), $filename);
        file_put_contents($path, $content);

        // Vich only uploads an UploadedFile, so it has to be one (in test mode, as it was not posted)
        $image = new TaskImage();
        $image->setFile(new UploadedFile($path, $filename, $contentType, null, true));
        $image->setType($type);
        $image->setTask($task);

        $this->entityManager->persist($image);
        $task->incrementImageCount();

        return true;
    }

    private function getExtension(string $contentType): string
    {
        return match (strtolower(trim(explode(';', $contentType)[0]))) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }
}
