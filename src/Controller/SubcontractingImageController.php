<?php

declare(strict_types=1);

namespace AppBundle\Controller;

use AppBundle\Entity\TaskImage;
use AppBundle\Service\Subcontracting\TaskImageLinks;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vich\UploaderBundle\Templating\Helper\UploaderHelper;

/**
 * Serves a proof of delivery to the contractor coop, through the signed link
 * we sent with our event. No user is logged in: the signature is the access.
 *
 * @see TaskImageLinks
 */
class SubcontractingImageController extends AbstractController
{
    public function __construct(
        private TaskImageLinks $taskImageLinks,
        private EntityManagerInterface $entityManager,
        private UploaderHelper $uploaderHelper,
        private Filesystem $taskImagesFilesystem,
    ) {
    }

    #[Route(path: '/subcontracting/images/{id}', name: TaskImageLinks::ROUTE, methods: ['GET'], requirements: ['id' => '\d+'])]
    public function taskImageAction(int $id, Request $request): Response
    {
        if (!$this->taskImageLinks->isValid($request, Carbon::now())) {
            throw new AccessDeniedHttpException('Invalid or expired link');
        }

        /** @var ?TaskImage $image */
        $image = $this->entityManager->getRepository(TaskImage::class)->find($id);
        if (is_null($image)) {
            throw $this->createNotFoundException(sprintf('Task image #%d not found', $id));
        }

        try {
            $path = $this->uploaderHelper->asset($image, 'file');
            $contents = $this->taskImagesFilesystem->read($path);
            $mimeType = $this->taskImagesFilesystem->mimeType($path);
        } catch (FilesystemException $e) {
            throw $this->createNotFoundException(sprintf('Task image #%d could not be read', $id), $e);
        }

        return new Response($contents, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => sprintf('inline; filename="%s"', $image->getImageName()),
        ]);
    }
}
