<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Enum\TaskImageType;
use AppBundle\Service\Subcontracting\TaskImageLinks;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

class TaskImageLinksTest extends TestCase
{
    private TaskImageLinks $links;

    public function setUp(): void
    {
        $routes = new RouteCollection();
        $routes->add(TaskImageLinks::ROUTE, new Route('/subcontracting/images/{id}'));

        $this->links = new TaskImageLinks(
            new UrlGenerator($routes, new RequestContext('', 'GET', 'b.coopcycle.org', 'https')),
            new UriSigner('s3cr3t'),
        );
    }

    public function testSignsALinkPerImage(): void
    {
        $links = $this->links->forTask($this->createTask(12, 13), new \DateTimeImmutable('2026-12-07 09:00:00'));

        $this->assertSame([12, 13], array_column($links, 'id'));
        $this->assertStringStartsWith('https://b.coopcycle.org/subcontracting/images/12?', $links[0]['url']);
        $this->assertStringStartsWith('https://b.coopcycle.org/subcontracting/images/13?', $links[1]['url']);
        $this->assertStringContainsString('_hash=', $links[0]['url']);
    }

    public function testTellsTheSignatureFromThePhotos(): void
    {
        $task = $this->createTask(12, 13);
        $task->getImages()->first()->setType(TaskImageType::SIGNATURE);

        $links = $this->links->forTask($task, new \DateTimeImmutable('2026-12-07 09:00:00'));

        $this->assertSame(['signature', null], array_column($links, 'type'));
    }

    public function testALinkIsValidForADay(): void
    {
        [['url' => $link]] = $this->links->forTask($this->createTask(12), new \DateTimeImmutable('2026-12-07 09:00:00'));

        $this->assertTrue($this->links->isValid(Request::create($link), new \DateTimeImmutable('2026-12-08 08:59:00')));
        $this->assertFalse($this->links->isValid(Request::create($link), new \DateTimeImmutable('2026-12-08 09:00:00')));
    }

    public function testATamperedLinkIsRefused(): void
    {
        [['url' => $link]] = $this->links->forTask($this->createTask(12), new \DateTimeImmutable('2026-12-07 09:00:00'));

        $otherImage = str_replace('/images/12?', '/images/13?', $link);
        $later = preg_replace('/expires=\d+/', 'expires=4102444800', $link);

        $now = new \DateTimeImmutable('2026-12-07 10:00:00');
        $this->assertFalse($this->links->isValid(Request::create($otherImage), $now));
        $this->assertFalse($this->links->isValid(Request::create($later), $now));
    }

    private function createTask(int ...$imageIds): Task
    {
        $task = new Task();

        foreach ($imageIds as $id) {
            $image = new TaskImage();
            $property = new \ReflectionProperty(TaskImage::class, 'id');
            $property->setValue($image, $id);

            $task->addImage($image);
        }

        return $task;
    }
}
