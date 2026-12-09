<?php

namespace AppBundle\Controller;

use AppBundle\Entity\Incident\IncidentImage;
use AppBundle\Entity\TaskImage;
use AppBundle\Pixabay\Client as PixabayClient;
use AppBundle\Service\SettingsManager;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;
use Liip\ImagineBundle\Exception\Binary\Loader\NotLoadableException;
use Liip\ImagineBundle\Exception\Imagine\Filter\NonExistingFilterException;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Liip\ImagineBundle\Imagine\Data\DataManager;
use Liip\ImagineBundle\Imagine\Filter\FilterManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Vich\UploaderBundle\Templating\Helper\UploaderHelperInterface;

class AssetsController extends AbstractController
{

    public function __construct(
        private UploaderHelperInterface $uploaderHelper,
        private Filesystem $taskImagesFilesystem,
        private Filesystem $incidentImagesFilesystem,
    ) { }


    #[Route(path: '/assets/banner.svg', name: 'assets_banner_svg')]
    public function bannerAction(Request $request, Filesystem $assetsFilesystem, CacheInterface $appCache)
    {
        try {
            if (!$assetsFilesystem->fileExists('banner.svg')) {
                throw $this->createNotFoundException();
            }
        } catch (UnableToCheckFileExistence $e) {
            throw $this->createNotFoundException();
        }

        $svg = $appCache->get('banner_svg', function (ItemInterface $item) use ($assetsFilesystem) {

            $item->expiresAfter(3600);

            try {
                return $assetsFilesystem->read('banner.svg');
            } catch (UnableToReadFile $e) {
                $item->expiresAfter(0);
                return null;
            }
        });

        if (null === $svg) {
            throw $this->createNotFoundException();
        }

        $response = new Response((string) $svg);

        $response->headers->add(['Content-Type' => 'image/svg+xml']);

        return $response;
    }

    #[Route(path: '/assets/banner_background', name: 'assets_banner_background')]
    public function bannerBackgroundAction(Filesystem $assetsFilesystem, SettingsManager $settingsManager): Response
    {
        $filename = $settingsManager->get('banner_background_image');
        if (!$filename) {
            throw $this->createNotFoundException();
        }

        try {
            $content = $assetsFilesystem->read($filename);
        } catch (UnableToReadFile $e) {
            throw $this->createNotFoundException();
        }
        $mimeType = str_ends_with($filename, '.png') ? 'image/png' : 'image/jpeg';

        $response = new Response($content, 200, ['Content-Type' => $mimeType]);

        // The URL is versioned with the last modification time, see AppearanceRuntime::getBannerBackgroundUrl()
        $response->setPublic();
        $response->setMaxAge(60 * 60 * 24 * 7);
        // The image doesn't depend on the user, keep it public even if the session was started
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    /**
     * @see https://github.com/liip/LiipImagineBundle/issues/971
     * @see https://github.com/liip/LiipImagineBundle/issues/1032
     */
    #[Route(path: '/media/cache/{filter}/{path}', name: 'liip_imagine_cache', requirements: ['filter' => '^(?!resolve)[A-z0-9_-]*', 'path' => \Symfony\Component\Routing\Requirement\Requirement::CATCH_ALL])]
    public function liipImagineCacheAction($filter, $path, Request $request,
        CacheManager $cacheManager,
        DataManager $dataManager,
        FilterManager $filterManager)
    {
        try {

            $binary = $dataManager->find($filter, $path);
            $binary = $filterManager->applyFilter($binary, $filter);

            $cacheManager->store($binary, $path, $filter);

            return new Response($binary->getContent(), 200, ['Content-Type' => $binary->getMimeType()]);

        } catch (NotLoadableException|NonExistingFilterException $e) {
            throw $this->createNotFoundException();
        }
    }

    #[Route(path: '/placeholder/{filter}/placeholders/{hashid}.jpg', name: 'placeholder_image')]
    public function placeholderImageAction($filter, $hashid, Request $request,
        PixabayClient $pixabay,
        Filesystem $restaurantImagesFilesystem)
    {
        $path = "placeholders/{$hashid}.jpg";

        try {
            $exists = $restaurantImagesFilesystem->fileExists($path);
        } catch (UnableToCheckFileExistence $e) {
            $exists = true; // assume it exists, skip the write
        }

        if (!$exists) {
            $results = $pixabay->search('', rand(1, 10));
            $context = stream_context_create(['http' => ['timeout' => 5]]);
            try {
                $restaurantImagesFilesystem->write(
                    $path,
                    file_get_contents($results[rand(0, 19)]['webformatURL'], false, $context)
                );
            } catch (UnableToWriteFile $e) {
                // TODO Log error
            }
        }

        return $this->redirectToRoute('liip_imagine_cache', [
            'filter' => $filter,
            'path' => $path,
        ], 301);
    }


    #[Route(path: '/media/tasks/images/{path}', name: 'task_image_public', methods: ['GET'])]
    public function taskImagePublicAction($path, Request $request, EntityManagerInterface $entityManager): Response
    {
        $object = $entityManager->getRepository(TaskImage::class)->findOneBy([
            'imageName' => $path
        ]);
        if (is_null($object)) {
            throw $this->createNotFoundException();
        }
        try {
            $imagePath = $this->uploaderHelper->asset($object, 'file');
            $imageBin = $this->taskImagesFilesystem->read($imagePath);
            $mimeType = $this->taskImagesFilesystem->mimeType($imagePath);
        } catch (\Exception $e) {
            throw $this->createNotFoundException(previous: $e);
        }
        return new Response($imageBin, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => sprintf('inline; filename="%s"', $path)
        ]);
    }

    #[Route(path: '/media/incidents/images/{path}', name: 'incident_image_public', methods: ['GET'])]
    public function incidentImagePublicAction($path, Request $request, EntityManagerInterface $entityManager): Response
    {
        $object = $entityManager->getRepository(IncidentImage::class)->findOneBy([
            'imageName' => $path
        ]);
        if (is_null($object)) {
            throw $this->createNotFoundException();
        }
        try {
            $imagePath = $this->uploaderHelper->asset($object, 'file');
            $imageBin = $this->incidentImagesFilesystem->read($imagePath);
            $mimeType = $this->incidentImagesFilesystem->mimeType($imagePath);
        } catch (\Exception $e) {
            throw $this->createNotFoundException();
        }
        return new Response($imageBin, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => sprintf('inline; filename="%s"', $path)
        ]);
    }

    #[Route(path: '/documents/{path}', name: 'document_public', methods: ['GET'], requirements: ['path' => '[0-9a-z\-]+\/.+'])]
    public function documentPublicAction($path, Filesystem $documentsFilesystem): Response
    {
        try {
            $contents = $documentsFilesystem->read($path);
            $mimeType = $documentsFilesystem->mimeType($path);
        } catch (\Exception $e) {
            throw $this->createNotFoundException();
        }

        return new Response($contents, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => sprintf('inline; filename="%s"', $path)
        ]);
    }
}
