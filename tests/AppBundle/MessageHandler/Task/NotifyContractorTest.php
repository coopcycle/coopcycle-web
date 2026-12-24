<?php

declare(strict_types=1);

namespace Tests\AppBundle\MessageHandler\Task;

use AppBundle\Domain\Task\Event\TaskDone;
use AppBundle\Domain\Task\Event\TaskFailed;
use AppBundle\Domain\Task\Event\TaskIncidentReported;
use AppBundle\Domain\Task\Event\TaskStarted;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\MessageHandler\Task\NotifyContractor;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class NotifyContractorTest extends TestCase
{
    use ProphecyTrait;

    public function testReportsTheProgressOfARequestBornDelivery(): void
    {
        $delivery = Delivery::create();
        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();
        $request = $this->prophesize(SubcontractRequest::class)->reveal();

        $repository = $this->prophesize(EntityRepository::class);
        $repository->findOneBy(['delivery' => $delivery])->willReturn($request);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($repository->reveal());

        $incident = new Incident();

        $notifier = $this->prophesize(ContractorNotifier::class);
        $notifier->taskStarted($request, $pickup)->shouldBeCalledOnce();
        $notifier->taskDone($request, $pickup, 'Picked up')->shouldBeCalledOnce();
        $notifier->taskFailed($request, $dropoff, 'Nobody home', 'NOBODY_HOME')->shouldBeCalledOnce();
        $notifier->taskIncident($request, $dropoff, $incident)->shouldBeCalledOnce();

        $handler = new NotifyContractor($entityManager->reveal(), $notifier->reveal());

        $handler(new TaskStarted($pickup));
        $handler(new TaskDone($pickup, 'Picked up'));
        $handler(new TaskFailed($dropoff, 'Nobody home', 'NOBODY_HOME'));
        $handler(new TaskIncidentReported($dropoff, 'NOBODY_HOME', 'Nobody home', [], $incident));
    }

    public function testTheIncidentReportedWhileFailingATaskIsNotSentTwice(): void
    {
        $delivery = Delivery::create();

        $repository = $this->prophesize(EntityRepository::class);
        $repository->findOneBy(['delivery' => $delivery])->willReturn($this->prophesize(SubcontractRequest::class)->reveal());

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($repository->reveal());

        $notifier = $this->prophesize(ContractorNotifier::class);
        $notifier->taskIncident(Argument::cetera())->shouldNotBeCalled();

        $handler = new NotifyContractor($entityManager->reveal(), $notifier->reveal());

        // MarkAsFailedHandler reports it without an Incident
        $handler(new TaskIncidentReported($delivery->getDropoff(), 'NOBODY_HOME', 'Nobody home'));
    }

    public function testWhatOurDispatchersHaveToReviewIsNotSent(): void
    {
        $delivery = Delivery::create();

        $repository = $this->prophesize(EntityRepository::class);
        $repository->findOneBy(['delivery' => $delivery])->willReturn($this->prophesize(SubcontractRequest::class)->reveal());

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($repository->reveal());

        $notifier = $this->prophesize(ContractorNotifier::class);
        $notifier->taskIncident(Argument::cetera())->shouldNotBeCalled();

        $handler = new NotifyContractor($entityManager->reveal(), $notifier->reveal());

        $incident = new Incident();
        $incident->setFailureReasonCode(Incident::PRICE_REVIEW_NEEDED);

        $handler(new TaskIncidentReported($delivery->getPickup(), Incident::PRICE_REVIEW_NEEDED, null, [], $incident));
    }

    public function testIgnoresOurOwnDeliveries(): void
    {
        $delivery = Delivery::create();

        $repository = $this->prophesize(EntityRepository::class);
        $repository->findOneBy(['delivery' => $delivery])->willReturn(null);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractRequest::class)->willReturn($repository->reveal());

        $notifier = $this->prophesize(ContractorNotifier::class);
        $notifier->taskDone(Argument::cetera())->shouldNotBeCalled();

        $handler = new NotifyContractor($entityManager->reveal(), $notifier->reveal());

        $handler(new TaskDone($delivery->getDropoff()));
        $handler(new TaskDone(new Task()));
    }
}
