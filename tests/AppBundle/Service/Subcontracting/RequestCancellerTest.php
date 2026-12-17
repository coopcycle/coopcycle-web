<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use AppBundle\Service\Subcontracting\RequestCanceller;
use AppBundle\Service\Subcontracting\RequestLocker;
use AppBundle\Service\TaskManager;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\DelayedMessageHandlingException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

class RequestCancellerTest extends TestCase
{
    use ProphecyTrait;

    /**
     * Seen end to end: cancelling the last task cancels the order in a
     * Messenger handler, whose flush stops our subcontractor.
     */
    public function testOurSubcontractorsRefusalStaysAConflictThroughMessenger(): void
    {
        $refusal = new ConflictHttpException('Coop C a déjà récupéré cette livraison');
        $envelope = new Envelope(new \stdClass());
        $wrapped = new DelayedMessageHandlingException([new HandlerFailedException($envelope, [$refusal])], $envelope);

        foreach (['cancel', 'release'] as $method) {
            try {
                $this->createCanceller($wrapped)->$method($this->createRequest(), 'No courier left');
                $this->fail(sprintf('%s went through', $method));
            } catch (ConflictHttpException $e) {
                $this->assertSame($refusal, $e);
            }
        }
    }

    public function testOtherErrorsAreLeftAsTheyAre(): void
    {
        $error = new \RuntimeException('Database is gone');

        $this->expectExceptionObject($error);

        $this->createCanceller($error)->cancel($this->createRequest());
    }

    private function createCanceller(\Throwable $thrown): RequestCanceller
    {
        $locker = $this->prophesize(RequestLocker::class);
        $locker->whileAccepted(Argument::cetera())->willThrow($thrown);

        $notifier = $this->prophesize(ContractorNotifier::class);
        $notifier->requestCancelled(Argument::any())->shouldNotBeCalled();
        $notifier->requestReleased(Argument::any())->shouldNotBeCalled();

        return new RequestCanceller(
            $locker->reveal(),
            $this->prophesize(TaskManager::class)->reveal(),
            $notifier->reveal(),
            new NullLogger(),
        );
    }

    private function createRequest(): SubcontractRequest
    {
        return SubcontractRequest::create(new Contractor(), 'remote', [], 1250, ['a.coopcycle.org'], new \DateTimeImmutable('+30 minutes'));
    }
}
