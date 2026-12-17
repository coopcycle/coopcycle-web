<?php

namespace Tests\AppBundle\Action\Task;

use AppBundle\Action\Task\Cancel;
use AppBundle\Domain\Order\Event\OrderCancelled;
use AppBundle\Entity\Task;
use AppBundle\Service\TaskManager;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\DelayedMessageHandlingException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

class CancelTest extends TestCase
{
    use ProphecyTrait;

    public function testASubcontractorRefusingWhileTheOrderIsCancelledIsAConflict(): void
    {
        $task = new Task();
        $refusal = new ConflictHttpException('Coop B picked it up');

        // Cancelling all the tasks cancels the order: the refusal comes from its handler
        $wrapped = new DelayedMessageHandlingException([
            new HandlerFailedException(new Envelope($this->prophesize(OrderCancelled::class)->reveal()), [$refusal]),
        ]);

        $taskManager = $this->prophesize(TaskManager::class);
        $taskManager->cancel($task, true)->willThrow($wrapped);

        $this->expectExceptionObject($refusal);

        (new Cancel($taskManager->reveal()))($task);
    }

    public function testAnyOtherFailureIsLeftAsItIs(): void
    {
        $task = new Task();
        $failure = new \RuntimeException('Something else');

        $taskManager = $this->prophesize(TaskManager::class);
        $taskManager->cancel($task, true)->willThrow($failure);

        $this->expectExceptionObject($failure);

        (new Cancel($taskManager->reveal()))($task);
    }
}
