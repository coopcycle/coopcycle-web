<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Enum\TaskImageType;
use AppBundle\Service\Subcontracting\TaskImageCopier;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class TaskImageCopierTest extends TestCase
{
    use ProphecyTrait;

    private Subcontractor $subcontractor;
    private ObjectProphecy $entityManager;
    /** @var TaskImage[] */
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->subcontractor = (new Subcontractor())->setName('Coop B')->setBaseUrl('https://b.coopcycle.org');

        $this->entityManager = $this->prophesize(EntityManagerInterface::class);
        // Prophecy binds the callback to the prophecy, so $this can't be used in it
        $persisted = &$this->persisted;
        $this->entityManager->persist(Argument::type(TaskImage::class))->will(function (array $args) use (&$persisted): void {
            $persisted[] = $args[0];
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->persisted as $image) {
            @unlink($image->getFile()->getPathname());
        }
    }

    public function testCopiesTheImagesAsOurOwn(): void
    {
        $task = new Task();
        $client = new MockHttpClient([
            new MockResponse('png bytes', ['response_headers' => ['content-type' => 'image/png']]),
        ]);

        $this->copier($client)->copy($task, $this->subcontractor, [
            ['id' => 12, 'type' => 'signature', 'url' => 'https://b.coopcycle.org/subcontracting/images/12?_hash=abc&expires=1'],
        ]);

        $this->assertCount(1, $this->persisted);
        $this->assertSame($task, $this->persisted[0]->getTask());
        $this->assertSame(TaskImageType::SIGNATURE, $this->persisted[0]->getType());
        $this->assertStringEndsWith('.png', $this->persisted[0]->getFile()->getClientOriginalName());
        $this->assertSame('png bytes', file_get_contents($this->persisted[0]->getFile()->getPathname()));
    }

    public function testOnlyFollowsLinksToTheSubcontractor(): void
    {
        $client = new MockHttpClient(function (): MockResponse {
            $this->fail('No request expected');
        });

        $this->copier($client)->copy(new Task(), $this->subcontractor, [
            ['id' => 12, 'type' => null, 'url' => 'https://evil.example.org/subcontracting/images/12'],
            ['id' => 13, 'type' => null, 'url' => 'http://169.254.169.254/latest/meta-data'],
        ]);

        $this->assertSame([], $this->persisted);
    }

    public function testAnImageThatCannotBeDownloadedIsSkipped(): void
    {
        $task = new Task();
        $client = new MockHttpClient([
            new MockResponse('', ['http_code' => 403]),
            new MockResponse('jpeg bytes', ['response_headers' => ['content-type' => 'image/jpeg']]),
        ]);

        $this->copier($client)->copy($task, $this->subcontractor, [
            ['id' => 12, 'type' => null, 'url' => 'https://b.coopcycle.org/subcontracting/images/12?expired'],
            ['id' => 13, 'type' => null, 'url' => 'https://b.coopcycle.org/subcontracting/images/13'],
        ]);

        $this->assertCount(1, $this->persisted);
        $this->assertNull($this->persisted[0]->getType());
        $this->assertStringEndsWith('.jpg', $this->persisted[0]->getFile()->getClientOriginalName());
    }

    public function testAnImageIsCopiedOnceUnlessItFailed(): void
    {
        $task = new Task();
        $images = [
            ['id' => 12, 'type' => 'photo', 'url' => 'https://b.coopcycle.org/subcontracting/images/12'],
            ['id' => 13, 'type' => 'photo', 'url' => 'https://b.coopcycle.org/subcontracting/images/13'],
        ];

        // Two requests the first time, only the failed one again
        $client = new MockHttpClient([
            new MockResponse('first', ['response_headers' => ['content-type' => 'image/jpeg']]),
            new MockResponse('', ['http_code' => 503]),
            new MockResponse('second', ['response_headers' => ['content-type' => 'image/jpeg']]),
        ]);
        $copier = $this->copier($client);

        $copier->copy($task, $this->subcontractor, $images);
        $this->assertCount(1, $this->persisted);

        $copier->copy($task, $this->subcontractor, $images);
        $copier->copy($task, $this->subcontractor, $images);

        $this->assertCount(2, $this->persisted);
        $this->assertSame(3, $client->getRequestsCount());
    }

    private function copier(MockHttpClient $client): TaskImageCopier
    {
        return new TaskImageCopier($client, $this->entityManager->reveal(), new NullLogger());
    }
}
