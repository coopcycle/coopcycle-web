<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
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
 */
class TaskImageCopier
{
    public function __construct(
        private HttpClientInterface $client,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @param string[] $urls
     */
    public function copy(Task $task, Subcontractor $subcontractor, array $urls): void
    {
        foreach ($urls as $url) {
            $this->copyOne($task, $subcontractor, $url);
        }
    }

    private function copyOne(Task $task, Subcontractor $subcontractor, string $url): void
    {
        $logContext = [
            'subcontractor' => $subcontractor->getHost(),
            'task_id' => $task->getId(),
            'url' => $url,
        ];

        if (parse_url($url, PHP_URL_HOST) !== $subcontractor->getHost()) {
            $this->subcontractingLogger->warning('Image link not on the subcontractor\'s instance, not copied', $logContext);

            return;
        }

        try {
            $response = $this->client->request('GET', $url, ['timeout' => 10]);
            $content = $response->getContent();
            $contentType = $response->getHeaders()['content-type'][0] ?? '';
        } catch (ExceptionInterface $e) {
            // The task is done all the same: a missing proof is not worth blocking it
            $this->subcontractingLogger->error(sprintf('Could not copy image: %s', $e->getMessage()), $logContext);

            return;
        }

        $filename = sprintf('%s.%s', uniqid('subcontract_', true), $this->getExtension($contentType));
        $path = sprintf('%s/%s', sys_get_temp_dir(), $filename);
        file_put_contents($path, $content);

        // Vich only uploads an UploadedFile, so it has to be one (in test mode, as it was not posted)
        $image = new TaskImage();
        $image->setFile(new UploadedFile($path, $filename, $contentType, null, true));
        $image->setTask($task);

        $this->entityManager->persist($image);
        $task->incrementImageCount();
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
