<?php

declare(strict_types=1);

namespace Tests\AppBundle\Doctrine\EventSubscriber;

use AppBundle\Doctrine\EventSubscriber\TaskEtaSubscriber;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\TaskList\Item;
use AppBundle\Entity\TaskListRepository;
use AppBundle\Entity\User;
use AppBundle\Service\Eta\TaskListEtaUpdater;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class TaskEtaSubscriberTest extends TestCase
{
    use ProphecyTrait;

    private $etaUpdater;
    private $taskListRepository;
    private $metadata;
    private UnitOfWork&MockObject $uow;
    private EntityManagerInterface&MockObject $entityManager;

    public function setUp(): void
    {
        // PROPHESIZE
        $this->etaUpdater = $this->prophesize(TaskListEtaUpdater::class);
        $this->taskListRepository = $this->prophesize(TaskListRepository::class);

        // MOCK DOCTRINE
        // PHPUnit mocks, as Prophecy can't double UnitOfWork::getEntityChangeSet(), which returns by reference
        $this->metadata = new ClassMetadata(Task::class);
        $this->uow = $this->createMock(UnitOfWork::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('getUnitOfWork')->willReturn($this->uow);
        $this->entityManager->method('getClassMetadata')->with(Task::class)->willReturn($this->metadata);
    }

    /**
     * @param array<int,object> $insertions
     * @param array<int,object> $updates
     * @param array<int,object> $deletions
     * @param array<int,array{object,array}> $changeSets
     */
    private function scheduleChanges(array $insertions, array $updates, array $deletions, array $changeSets = []): void
    {
        $this->uow->method('getScheduledEntityInsertions')->willReturn($insertions);
        $this->uow->method('getScheduledEntityUpdates')->willReturn($updates);
        $this->uow->method('getScheduledEntityDeletions')->willReturn($deletions);
        $this->uow->method('getEntityChangeSet')->willReturnCallback(function (object $entity) use ($changeSets) {
            $found = array_values(array_filter($changeSets, fn(array $pair) => $pair[0] === $entity));

            return empty($found) ? [] : $found[0][1];
        });
        $this->uow->method('isScheduledForDelete')->willReturnCallback(
            fn(object $entity) => in_array($entity, $deletions, true)
        );
    }

    private function createSubscriber(): TaskEtaSubscriber
    {
        return new TaskEtaSubscriber($this->etaUpdater->reveal(), $this->taskListRepository->reveal());
    }

    public function testReorderedListIsRecomputedOnce(): void
    {
        $taskList = new TaskList();
        $first = new Item();
        $second = new Item();
        $taskList->addItem($first);
        $taskList->addItem($second);

        $task = new Task();

        $this->scheduleChanges([], [$first, $second], []);

        $this->etaUpdater->update($taskList, Argument::type(\DateTimeImmutable::class))
            ->willReturn([$task])
            ->shouldBeCalledOnce();

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->metadata, $task);

        $this->createSubscriber()->onFlush(new OnFlushEventArgs($this->entityManager));
    }

    public function testListLosingAnItemIsRecomputed(): void
    {
        $taskList = new TaskList();

        // What TaskList::removeTask() leaves: an item without a parent
        $removed = new Item();

        $this->scheduleChanges([], [], [$removed], [[$removed, ['parent' => [$taskList, null]]]]);

        $this->etaUpdater->update($taskList, Argument::type(\DateTimeImmutable::class))
            ->willReturn([])
            ->shouldBeCalledOnce();

        $this->createSubscriber()->onFlush(new OnFlushEventArgs($this->entityManager));
    }

    public function testCompletedTaskRecomputesItsList(): void
    {
        $courier = new User();
        $taskList = new TaskList();

        $task = new Task();
        $task->assignTo($courier);

        $this->scheduleChanges([], [$task], [], [[$task, ['status' => [Task::STATUS_DOING, Task::STATUS_DONE]]]]);

        $this->taskListRepository->findTaskListContainingTask($task, $courier)
            ->willReturn($taskList);

        $this->etaUpdater->update($taskList, Argument::type(\DateTimeImmutable::class))
            ->willReturn([])
            ->shouldBeCalledOnce();

        $this->createSubscriber()->onFlush(new OnFlushEventArgs($this->entityManager));
    }

    public function testStartedTaskChangesNothing(): void
    {
        $task = new Task();
        $task->assignTo(new User());

        $this->scheduleChanges([], [$task], [], [[$task, ['status' => [Task::STATUS_TODO, Task::STATUS_DOING]]]]);

        $this->taskListRepository->findTaskListContainingTask(Argument::cetera())->shouldNotBeCalled();
        $this->etaUpdater->update(Argument::cetera())->shouldNotBeCalled();

        $this->createSubscriber()->onFlush(new OnFlushEventArgs($this->entityManager));
    }

    public function testDeletedListIsSkipped(): void
    {
        $taskList = new TaskList();
        $item = new Item();
        $taskList->addItem($item);

        $this->scheduleChanges([], [], [$item, $taskList]);

        $this->etaUpdater->update(Argument::cetera())->shouldNotBeCalled();

        $this->createSubscriber()->onFlush(new OnFlushEventArgs($this->entityManager));
    }
}
