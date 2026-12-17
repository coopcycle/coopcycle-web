<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Message\Subcontracting\SubcontractRequestUpdated;
use AppBundle\Service\LiveUpdates;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Requests expire within minutes: the boards of the subcontractor hear of a
 * new one, or of its answer, at once. Runs against a real flush, rolled back
 * after each test.
 */
class SubcontractRequestLiveUpdateSubscriberTest extends KernelTestCase
{
    private ?EntityManagerInterface $entityManager;

    /** @var array<int,array{0:mixed,1:array}> */
    private array $published = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $container = self::getContainer();

        $liveUpdates = $this->createMock(LiveUpdates::class);
        $liveUpdates->method('toDispatchers')->willReturnCallback(function ($message, array $data = []): void {
            $this->published[] = [$message, $data];
        });
        $container->set(LiveUpdates::class, $liveUpdates);

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        $this->entityManager->close();
        $this->entityManager = null;

        parent::tearDown();
    }

    public function testTheBoardsHearOfANewRequest(): void
    {
        $this->createRequest();

        $this->assertSame([['state' => 'pending', 'contractorName' => 'Coop A']], $this->publishedRequests());
    }

    public function testTheBoardsHearOfTheAnswer(): void
    {
        $request = $this->createRequest();
        $this->published = [];

        $request->reject('No courier left');
        $this->entityManager->flush();

        $this->assertSame([['state' => 'rejected', 'contractorName' => 'Coop A']], $this->publishedRequests());
    }

    public function testNothingIsSentWhenTheStateStays(): void
    {
        $request = $this->createRequest();
        $this->published = [];

        $this->entityManager->flush();

        $this->assertSame([], $this->publishedRequests());
    }

    private function publishedRequests(): array
    {
        $updates = array_filter($this->published, fn (array $published): bool => $published[0] instanceof SubcontractRequestUpdated);

        return array_values(array_map(fn (array $published): array => $published[1], $updates));
    }

    private function createRequest(): SubcontractRequest
    {
        $store = new Store();
        $store->setName('Coop A');

        $contractor = new Contractor();
        $contractor->setStore($store);
        $contractor->setBaseUrl('https://a.coopcycle.org');

        $request = SubcontractRequest::create(
            $contractor,
            'a1b2c3',
            ['tasks' => []],
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('+30 minutes'),
        );

        $this->entityManager->persist($store);
        $this->entityManager->persist($contractor);
        $this->entityManager->persist($request);
        $this->entityManager->flush();

        return $request;
    }
}
