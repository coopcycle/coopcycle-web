<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Signed, short-lived links to a task's proof of delivery, for the contractor.
 *
 * The contractor downloads the images when it processes our event and keeps
 * its own copy: its clients ask it for proof weeks later, so it must not
 * depend on our links or on how long we keep the files.
 *
 * Security:
 * - The link carries the image id and an expiry, signed with the app secret
 * - Changing the id or the expiry breaks the signature
 * - Once expired, the link is refused even with a valid signature
 */
class TaskImageLinks
{
    public const ROUTE = 'subcontracting_task_image';

    // Long enough for the contractor to retry processing the event a few times
    private const TTL = '+1 day';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private UriSigner $uriSigner,
    ) {
    }

    /**
     * The id lets the contractor skip the images it already copied, the type
     * tells the signature from the photos (null when the app didn't say).
     *
     * @return array<int,array{id:int,type:?string,url:string}>
     */
    public function forTask(Task $task, \DateTimeInterface $now): array
    {
        $expires = \DateTimeImmutable::createFromInterface($now)->modify(self::TTL)->getTimestamp();

        return array_values(array_map(
            fn(TaskImage $image) => [
                'id' => $image->getId(),
                'type' => $image->getType()?->value,
                'url' => $this->uriSigner->sign($this->urlGenerator->generate(
                    self::ROUTE,
                    ['id' => $image->getId(), 'expires' => $expires],
                    UrlGeneratorInterface::ABSOLUTE_URL
                )),
            ],
            $task->getImages()->toArray()
        ));
    }

    public function isValid(Request $request, \DateTimeInterface $now): bool
    {
        if (!$this->uriSigner->checkRequest($request)) {
            return false;
        }

        return $request->query->getInt('expires') > $now->getTimestamp();
    }
}
