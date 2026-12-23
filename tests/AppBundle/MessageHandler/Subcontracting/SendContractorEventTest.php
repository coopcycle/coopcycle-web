<?php

declare(strict_types=1);

namespace Tests\AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Message\Subcontracting\ContractorEvent;
use AppBundle\MessageHandler\Subcontracting\SendContractorEvent;
use AppBundle\Service\Subcontracting\TaskImageLinks;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\ServerException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class SendContractorEventTest extends TestCase
{
    use ProphecyTrait;

    const TASK_DONE_BODY = <<<JSON
    {"id":"6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21","type":"task.done","subcontract":"0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01","occurredAt":"2026-12-07T11:42:00+01:00","data":{"ref":"a.coopcycle.org/tasks/2","at":"2026-12-07T11:42:00+01:00","notes":"Left with the concierge","images":[{"id":12,"type":"signature","url":"https://b.coopcycle.org/subcontracting/images/12?_hash=abc&expires=1765190520"}]}}
    JSON;

    public function testPostsASignedEventToTheContractor(): void
    {
        // SET UP THE REQUEST AND ITS TASK
        $request = $this->createRequest();
        $task = new Task();

        $requestRepository = $this->prophesize(EntityRepository::class);
        $requestRepository->find(1)->willReturn($request);
        $taskRepository = $this->prophesize(EntityRepository::class);
        $taskRepository->find(2)->willReturn($task);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($requestRepository->reveal());
        $entityManager->getRepository(Task::class)->willReturn($taskRepository->reveal());

        $taskImageLinks = $this->prophesize(TaskImageLinks::class);
        $taskImageLinks->forTask($task, Argument::any())
            ->willReturn([['id' => 12, 'type' => 'signature', 'url' => 'https://b.coopcycle.org/subcontracting/images/12?_hash=abc&expires=1765190520']]);

        // RECORD THE CALL
        $calls = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls) {
            $calls[] = compact('method', 'url', 'options');

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $handler = new SendContractorEvent($entityManager->reveal(), $client, $taskImageLinks->reveal(), new NullLogger());

        $handler(new ContractorEvent(
            '6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21',
            ContractorEvent::TASK_DONE,
            1,
            '2026-12-07T11:42:00+01:00',
            ['ref' => 'a.coopcycle.org/tasks/2', 'at' => '2026-12-07T11:42:00+01:00', 'notes' => 'Left with the concierge'],
            2,
        ));

        $this->assertCount(1, $calls);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('https://a.coopcycle.org/api/subcontracting/events', $calls[0]['url']);
        $this->assertSame(self::TASK_DONE_BODY, $calls[0]['options']['body']);
        $this->assertContains(
            sprintf('X-CoopCycle-Signature: %s', base64_encode(hash_hmac('sha256', self::TASK_DONE_BODY, 'ev3nt-s3cr3t', true))),
            $calls[0]['options']['headers']
        );
    }

    public function testAnEventWithoutTaskHasNoImages(): void
    {
        $requestRepository = $this->prophesize(EntityRepository::class);
        $requestRepository->find(1)->willReturn($this->createRequest());

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($requestRepository->reveal());

        $bodies = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$bodies) {
            $bodies[] = json_decode($options['body'], true);

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $handler = new SendContractorEvent($entityManager->reveal(), $client, $this->prophesize(TaskImageLinks::class)->reveal(), new NullLogger());

        $handler(new ContractorEvent('6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21', ContractorEvent::REQUEST_REJECTED, 1, '2026-12-07T09:05:00+01:00', ['reason' => 'No courier left']));

        $this->assertSame(['reason' => 'No courier left'], $bodies[0]['data']);
        $this->assertSame('request.rejected', $bodies[0]['type']);
    }

    public function testAFailedCallThrowsSoTheEventIsRetried(): void
    {
        $requestRepository = $this->prophesize(EntityRepository::class);
        $requestRepository->find(1)->willReturn($this->createRequest());

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($requestRepository->reveal());

        $client = new MockHttpClient(new MockResponse('', ['http_code' => 503]));

        $handler = new SendContractorEvent($entityManager->reveal(), $client, $this->prophesize(TaskImageLinks::class)->reveal(), new NullLogger());

        $this->expectException(ServerException::class);

        $handler(new ContractorEvent('6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21', ContractorEvent::REQUEST_ACCEPTED, 1, '2026-12-07T09:05:00+01:00'));
    }

    private function createRequest(): SubcontractRequest
    {
        $contractor = new Contractor();
        $contractor->setStore(new Store());
        $contractor->setBaseUrl('https://a.coopcycle.org/');
        $contractor->setEventSecret('ev3nt-s3cr3t');

        return SubcontractRequest::create(
            $contractor,
            '0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01',
            [],
            1000,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07T09:30:00+01:00'),
        );
    }
}
