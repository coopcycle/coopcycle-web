<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractEvent;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractState;
use AppBundle\Exception\PreviousTaskNotCompletedException;
use AppBundle\Message\Subcontracting\SubcontractReturned;
use AppBundle\Service\LiveUpdates;
use AppBundle\Service\Subcontracting\Exception\SubcontractNotAcceptedException;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use AppBundle\Service\Subcontracting\SubcontractEventApplier;
use AppBundle\Service\Subcontracting\SubcontractHistory;
use AppBundle\Service\Subcontracting\TaskImageCopier;
use AppBundle\Service\TaskManager;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\NullLogger;
use Sylius\Component\Currency\Context\CurrencyContextInterface;
use Symfony\Component\Translation\IdentityTranslator;

class SubcontractEventApplierTest extends TestCase
{
    use ProphecyTrait;

    private const PICKUP_REF = 'a.coopcycle.org/tasks/1';
    private const DROPOFF_REF = 'a.coopcycle.org/tasks/2';

    private Delivery $delivery;
    private Subcontract $subcontract;
    private ObjectProphecy $taskManager;
    private ObjectProphecy $taskImageCopier;
    private ObjectProphecy $createIncident;
    private ObjectProphecy $liveUpdates;
    private ObjectProphecy $history;

    /**
     * @var SubcontractEvent[] the events we already received
     */
    private array $received = [];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    protected function setUp(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07T11:00:00+01:00'));

        $this->delivery = Delivery::create();
        $this->setId($this->delivery->getPickup(), 1);
        $this->setId($this->delivery->getDropoff(), 2);

        $this->subcontract = Subcontract::create(
            (new Subcontractor())->setName('Coop B')->setBaseUrl('https://b.coopcycle.org'),
            $this->delivery,
            array_values($this->delivery->getTasks()),
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07 09:30:00'),
        );

        // TaskManager does more, but this is what we read afterwards
        $this->taskManager = $this->prophesize(TaskManager::class);
        $this->taskManager->markAsDone(Argument::cetera())->will(fn (array $args) => $args[0]->setStatus(Task::STATUS_DONE));
        $this->taskManager->markAsFailed(Argument::cetera())->will(fn (array $args) => $args[0]->setStatus(Task::STATUS_FAILED));

        $this->taskImageCopier = $this->prophesize(TaskImageCopier::class);
        $this->createIncident = $this->prophesize(CreateIncident::class);
        $this->createIncident->__invoke(Argument::cetera())->willReturnArgument(0);
        $this->liveUpdates = $this->prophesize(LiveUpdates::class);
        $this->history = $this->prophesize(SubcontractHistory::class);
    }

    // ----------------------------------------------------------------------
    // THE REQUEST
    // ----------------------------------------------------------------------

    public function testAcceptsThePendingSubcontract(): void
    {
        $this->apply('request.accepted');

        $this->assertSame(SubcontractState::ACCEPTED, $this->subcontract->getState());
        $this->assertEquals(new \DateTime('2026-12-07T09:10:00+01:00'), $this->subcontract->getRespondedAt());
    }

    public function testARejectionGivesTheTasksBackAndTellsTheDispatchers(): void
    {
        $this->apply('request.rejected', ['reason' => 'No courier left']);

        $this->assertSame(SubcontractState::REJECTED, $this->subcontract->getState());
        $this->assertSame('No courier left', $this->subcontract->getRejectionReason());
        $this->assertNull($this->delivery->getPickup()->getSubcontract());
        $this->liveUpdates->toDispatchers(Argument::type(SubcontractReturned::class))->shouldHaveBeenCalledOnce();
        $this->history->returned($this->subcontract)->shouldHaveBeenCalledOnce();
    }

    public function testARejectionAfterWeTookTheTasksBackChangesNothing(): void
    {
        $this->subcontract->expire();

        $this->apply('request.rejected', ['reason' => 'No courier left']);

        $this->assertSame(SubcontractState::EXPIRED, $this->subcontract->getState());
        $this->liveUpdates->toDispatchers(Argument::any())->shouldNotHaveBeenCalled();
        $this->history->returned(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testAReleaseGivesTheTasksBackAndTellsTheDispatchers(): void
    {
        $this->accept();

        $this->apply('request.released', ['reason' => 'Courier sick']);

        $this->assertSame(SubcontractState::RELEASED, $this->subcontract->getState());
        $this->assertSame('Courier sick', $this->subcontract->getRejectionReason());
        $this->assertNull($this->delivery->getDropoff()->getSubcontract());
        $this->liveUpdates->toDispatchers(Argument::type(SubcontractReturned::class))->shouldHaveBeenCalledOnce();
        $this->history->returned($this->subcontract)->shouldHaveBeenCalledOnce();
    }

    public function testACancelWeAlreadyAppliedChangesNothing(): void
    {
        $this->accept();
        $this->subcontract->cancel($this->delivery->getPickup(), $this->delivery->getDropoff());

        $this->apply('request.cancelled');

        $this->assertSame(SubcontractState::CANCELLED, $this->subcontract->getState());
        $this->liveUpdates->toDispatchers(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testACancelOurSideMissedGivesTheTasksBack(): void
    {
        $this->accept();

        $this->apply('request.cancelled');

        $this->assertSame(SubcontractState::CANCELLED, $this->subcontract->getState());
        $this->assertNull($this->delivery->getPickup()->getSubcontract());
        $this->liveUpdates->toDispatchers(Argument::type(SubcontractReturned::class))->shouldHaveBeenCalledOnce();
    }

    // ----------------------------------------------------------------------
    // THE TASKS
    // ----------------------------------------------------------------------

    public function testStartsTheTask(): void
    {
        $this->accept();

        $this->apply('task.started', ['ref' => self::PICKUP_REF]);

        $this->taskManager->start($this->delivery->getPickup())->shouldHaveBeenCalledOnce();
    }

    public function testKeepsTheEtaOnOurTask(): void
    {
        $this->accept();

        $this->apply('task.eta', ['ref' => self::DROPOFF_REF, 'eta' => '2026-12-07T10:25:00+01:00']);

        $this->assertEquals(new \DateTime('2026-12-07T10:25:00+01:00'), $this->delivery->getDropoff()->getEta());
        $this->assertNull($this->delivery->getPickup()->getEta());
    }

    public function testNoEtaOnceTheirCourierIsGone(): void
    {
        $this->accept();
        $this->delivery->getDropoff()->setEta(new \DateTime('2026-12-07T10:25:00+01:00'));

        $this->apply('task.eta', ['ref' => self::DROPOFF_REF, 'eta' => null]);

        $this->assertNull($this->delivery->getDropoff()->getEta());
    }

    public function testAnOlderEtaComingLateIsIgnored(): void
    {
        $this->accept();
        $this->delivery->getDropoff()->setEta(new \DateTime('2026-12-07T10:40:00+01:00'));

        $newer = new SubcontractEvent('0d0c1f7e-1111-4c1b-9a1e-2b3c4d5e6f70', $this->subcontract, 'task.eta', new \DateTime('2026-12-07T09:30:00+01:00'), ['ref' => self::DROPOFF_REF, 'eta' => '2026-12-07T10:40:00+01:00']);
        $newer->applied(new \DateTime('2026-12-07T09:30:01+01:00'));
        $otherTask = new SubcontractEvent('0d0c1f7e-2222-4c1b-9a1e-2b3c4d5e6f70', $this->subcontract, 'task.eta', new \DateTime('2026-12-07T09:45:00+01:00'), ['ref' => self::PICKUP_REF, 'eta' => '2026-12-07T10:00:00+01:00']);
        $otherTask->applied(new \DateTime('2026-12-07T09:45:01+01:00'));
        $this->received = [$newer, $otherTask];

        $this->apply('task.eta', ['ref' => self::DROPOFF_REF, 'eta' => '2026-12-07T10:25:00+01:00'], '2026-12-07T09:20:00+01:00');

        $this->assertEquals(new \DateTime('2026-12-07T10:40:00+01:00'), $this->delivery->getDropoff()->getEta());
    }

    public function testNoEtaForADoneTask(): void
    {
        $this->accept();
        $this->delivery->getDropoff()->setStatus(Task::STATUS_DONE);

        $this->apply('task.eta', ['ref' => self::DROPOFF_REF, 'eta' => '2026-12-07T10:25:00+01:00']);

        $this->assertNull($this->delivery->getDropoff()->getEta());
    }

    public function testCompletesTheTaskWithItsProofs(): void
    {
        $this->accept();
        $images = [['id' => 12, 'type' => 'signature', 'url' => 'https://b.coopcycle.org/subcontracting/images/12?_hash=abc&expires=1']];

        $this->apply('task.done', ['ref' => self::PICKUP_REF, 'notes' => 'Left with the concierge', 'contactName' => 'Jane Doe', 'images' => $images]);

        $pickup = $this->delivery->getPickup();
        $this->taskImageCopier->copy($pickup, $this->subcontract->getSubcontractor(), $images)->shouldHaveBeenCalledOnce();
        $this->taskManager->markAsDone($pickup, 'Left with the concierge', 'Jane Doe')->shouldHaveBeenCalledOnce();
        $this->assertSame(SubcontractState::ACCEPTED, $this->subcontract->getState());
    }

    public function testCopiesThePhotosAddedOnceTheTaskIsDone(): void
    {
        $this->accept();
        $this->apply('task.done', ['ref' => self::PICKUP_REF]);
        $this->apply('task.done', ['ref' => self::DROPOFF_REF]);
        $images = [['id' => 13, 'type' => 'photo', 'url' => 'https://b.coopcycle.org/subcontracting/images/13']];

        $this->apply('task.images', ['ref' => self::DROPOFF_REF, 'images' => $images]);

        $this->taskImageCopier->copy($this->delivery->getDropoff(), $this->subcontract->getSubcontractor(), $images)->shouldHaveBeenCalledOnce();
    }

    public function testWhatHappenedKeepsItsTime(): void
    {
        $this->accept();

        // Told an hour later, by a coop in another timezone
        $this->apply('task.done', ['ref' => self::PICKUP_REF, 'at' => '2026-12-07T08:30:00+00:00'], '2026-12-07T10:30:00+01:00');

        $happenedAt = $this->delivery->getPickup()->getHappenedAt();
        $this->assertEquals(new \DateTime('2026-12-07T09:30:00+01:00'), $happenedAt);
        $this->assertSame(date_default_timezone_get(), $happenedAt->getTimezone()->getName());
    }

    public function testNothingHappensInTheFuture(): void
    {
        $this->accept();

        $this->apply('task.done', ['ref' => self::PICKUP_REF, 'at' => '2026-12-07T23:00:00+01:00']);

        $this->assertEquals(new \DateTime('2026-12-07T11:00:00+01:00'), $this->delivery->getPickup()->getHappenedAt());
    }

    public function testTheSubcontractIsCompletedWithItsLastTask(): void
    {
        $this->accept();

        $this->apply('task.done', ['ref' => self::PICKUP_REF]);
        $this->apply('task.done', ['ref' => self::DROPOFF_REF]);

        $this->assertSame(SubcontractState::COMPLETED, $this->subcontract->getState());
    }

    public function testATaskDoneTwiceIsCompletedOnce(): void
    {
        $this->accept();

        $this->apply('task.done', ['ref' => self::PICKUP_REF]);
        $this->apply('task.done', ['ref' => self::PICKUP_REF]);

        $this->taskManager->markAsDone(Argument::cetera())->shouldHaveBeenCalledOnce();
    }

    public function testTheDropoffBeforeThePickupIsRetried(): void
    {
        $this->accept();
        $this->taskManager->markAsDone(Argument::cetera())->willThrow(new PreviousTaskNotCompletedException('Pickup not done'));

        $this->expectException(PreviousTaskNotCompletedException::class);

        $this->apply('task.done', ['ref' => self::DROPOFF_REF]);
    }

    public function testAFailedTaskFailsTheSubcontract(): void
    {
        $this->accept();

        $this->apply('task.failed', ['ref' => self::DROPOFF_REF, 'failureReasonCode' => 'CUSTOMER_ABSENT', 'notes' => '']);

        $this->taskManager->markAsFailed($this->delivery->getDropoff(), null, null, 'CUSTOMER_ABSENT', true)->shouldHaveBeenCalledOnce();
        $this->assertSame(SubcontractState::FAILED, $this->subcontract->getState());
    }

    public function testAFailureOpensAnIncident(): void
    {
        $this->accept();

        $this->apply('task.failed', ['ref' => self::DROPOFF_REF, 'failureReasonCode' => 'REFUSED', 'notes' => 'Wrong size']);

        $this->createIncident->__invoke(Argument::that(fn (Incident $incident): bool =>
            $this->delivery->getDropoff() === $incident->getTask()
            && 'REFUSED' === $incident->getFailureReasonCode()
            && 'Wrong size' === $incident->getDescription()
            && new \DateTime('2026-12-07T09:10:00+01:00') == $incident->getCreatedAt()
        ), null)->shouldHaveBeenCalledOnce();
    }

    public function testAFailureWithoutReasonOpensAnIncidentWithATitle(): void
    {
        $this->accept();

        $this->apply('task.failed', ['ref' => self::DROPOFF_REF]);

        $this->createIncident->__invoke(Argument::that(fn (Incident $incident): bool =>
            'subcontracting.incident.failed' === $incident->getTitle()
            && is_null($incident->getFailureReasonCode())
        ), null)->shouldHaveBeenCalledOnce();
    }

    /**
     * @dataProvider reportedFailureProvider
     */
    public function testAFailureAlreadyReportedOpensNoOtherIncident(string $reported, ?string $reason, bool $opens): void
    {
        $this->accept();
        $incident = new Incident();
        $incident->setFailureReasonCode($reported);
        $this->delivery->getDropoff()->addIncident($incident);

        $this->apply('task.failed', ['ref' => self::DROPOFF_REF, 'failureReasonCode' => $reason]);

        $this->createIncident->__invoke(Argument::cetera())->shouldHaveBeenCalledTimes($opens ? 1 : 0);
        $this->taskManager->markAsFailed(Argument::cetera())->shouldHaveBeenCalledOnce();
    }

    public static function reportedFailureProvider(): array
    {
        return [
            'same reason' => ['NOT_AT_HOME', 'NOT_AT_HOME', false],
            'no reason, the incident has it' => ['NOT_AT_HOME', null, false],
            'another reason' => ['DAMAGED', 'NOT_AT_HOME', true],
            'late, then failed' => ['LATE', null, true],
            'an incident of the back office' => ['PRICE_REVIEW_NEEDED', null, true],
        ];
    }

    public function testOpensTheIncidentOnOurTask(): void
    {
        $this->accept();

        $this->apply('task.incident', [
            'ref' => self::DROPOFF_REF,
            'title' => 'Door code is wrong',
            'failureReasonCode' => 'WRONG_ADDRESS',
            'description' => 'The code 1234 does not open',
        ]);

        $this->createIncident->__invoke(Argument::that(fn (Incident $incident): bool =>
            $this->delivery->getDropoff() === $incident->getTask()
            && 'Door code is wrong' === $incident->getTitle()
            && 'WRONG_ADDRESS' === $incident->getFailureReasonCode()
            && 'The code 1234 does not open' === $incident->getDescription()
        ), null)->shouldHaveBeenCalledOnce();
    }

    public function testATaskEventBeforeTheAcceptanceIsRetried(): void
    {
        $this->expectException(SubcontractNotAcceptedException::class);

        $this->apply('task.started', ['ref' => self::PICKUP_REF]);
    }

    public function testIgnoresTaskEventsOnceTheTasksAreOursAgain(): void
    {
        $this->accept();
        $this->subcontract->release('Courier sick');

        $this->apply('task.done', ['ref' => self::PICKUP_REF]);

        $this->taskManager->markAsDone(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testIgnoresATaskWeDidNotHandOver(): void
    {
        $this->accept();

        $this->apply('task.done', ['ref' => 'a.coopcycle.org/tasks/99']);

        $this->taskManager->markAsDone(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    private function accept(): void
    {
        $this->subcontract->accept(new \DateTimeImmutable('2026-12-07 09:10:00'));
    }

    private function apply(string $type, array $data = [], string $occurredAt = '2026-12-07T09:10:00+01:00'): void
    {
        $event = new SubcontractEvent(
            '6f1c2a9e-3c1b-4d2e-9f60-8a7b5c4d3e21',
            $this->subcontract,
            $type,
            new \DateTime($occurredAt),
            $data,
        );

        $repository = $this->prophesize(EntityRepository::class);
        $repository->findBy(Argument::any())->willReturn($this->received);
        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(SubcontractEvent::class)->willReturn($repository->reveal());

        $applier = new SubcontractEventApplier(
            $this->taskManager->reveal(),
            new RequestPayloadBuilder(
                PhoneNumberUtil::getInstance(),
                $this->prophesize(CurrencyContextInterface::class)->reveal(),
                'a.coopcycle.org',
            ),
            $this->taskImageCopier->reveal(),
            $this->createIncident->reveal(),
            $this->liveUpdates->reveal(),
            $this->history->reveal(),
            new NullLogger(),
            $entityManager->reveal(),
            new IdentityTranslator(),
        );

        $applier->apply($event);
    }

    private function setId(Task $task, int $id): void
    {
        (new \ReflectionProperty(Task::class, 'id'))->setValue($task, $id);
    }
}
