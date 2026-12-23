<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Domain\Task\Event\TaskDone;
use AppBundle\Entity\Address;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskEvent;
use AppBundle\Entity\TaskImage;
use AppBundle\Enum\TaskImageType;
use AppBundle\Message\Subcontracting\ContractorEvent;
use AppBundle\Serializer\SubcontractRequestNormalizer;
use AppBundle\Service\Subcontracting\ContractorNotifier;
use AppBundle\Service\Subcontracting\TaskImageLinks;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * What the contractor learns of a task, from our events or when it asks.
 */
class ContractorNotifierTest extends TestCase
{
    use ProphecyTrait;

    private Delivery $delivery;
    private SubcontractRequest $request;

    /** @var ContractorEvent[] */
    private array $sent = [];

    protected function setUp(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07T11:00:00+01:00'));

        $this->delivery = Delivery::create();
        foreach ($this->delivery->getTasks() as $i => $task) {
            $task->setAddress((new Address())->setContactName('Acme'));
            $task->setMetadata(SubcontractRequest::TASK_REF_METADATA, sprintf('a.coopcycle.org/tasks/%d', $i + 1));
        }

        $this->request = SubcontractRequest::create(
            (new Contractor())->setStore(new Store()),
            '0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01',
            ['tasks' => [
                ['ref' => 'a.coopcycle.org/tasks/1', 'address' => ['contactName' => 'Acme']],
                ['ref' => 'a.coopcycle.org/tasks/2', 'address' => ['contactName' => 'Acme']],
            ]],
            1000,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07T09:30:00+01:00'),
        );
        (new \ReflectionProperty(SubcontractRequest::class, 'id'))->setValue($this->request, 1);
        $this->request->accept($this->delivery);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    public function testSaysWhoSigned(): void
    {
        $dropoff = $this->delivery->getDropoff();
        $dropoff->getAddress()->setContactName('Jane Doe');

        $this->notifier()->taskDone($this->request, $dropoff, null);

        $this->assertSame([
            'ref' => 'a.coopcycle.org/tasks/2',
            'at' => '2026-12-07T11:00:00+01:00',
            'notes' => '',
            'contactName' => 'Jane Doe',
        ], $this->sent[0]->getData());
    }

    public function testNobodySignedWhenTheNameIsTheOneWeReceived(): void
    {
        $this->notifier()->taskDone($this->request, $this->delivery->getDropoff(), null);

        $this->assertNull($this->sent[0]->getData()['contactName']);
    }

    public function testPassesOnTheTimeOurOwnSubcontractorGave(): void
    {
        $dropoff = $this->delivery->getDropoff();
        $dropoff->setHappenedAt(new \DateTime('2026-12-07T10:20:00+01:00'));

        $this->notifier()->taskDone($this->request, $dropoff, null);

        $this->assertSame('2026-12-07T10:20:00+01:00', $this->sent[0]->getData()['at']);
    }

    public function testTheContractorCanAskForWhatItMissed(): void
    {
        $pickup = $this->delivery->getPickup();
        $pickup->setStatus(Task::STATUS_DONE);
        $pickup->getAddress()->setContactName('Jane Doe');
        $pickup->addEvent(new TaskEvent($pickup, TaskDone::messageName(), ['notes' => 'Two pallets'], [], new \DateTime('2026-12-07T10:20:00+01:00')));
        $image = (new TaskImage())->setType(TaskImageType::PHOTO);
        $pickup->addImage($image);

        $links = [['id' => 12, 'type' => 'photo', 'url' => 'https://b.coopcycle.org/subcontracting/images/12']];
        $taskImageLinks = $this->prophesize(TaskImageLinks::class);
        $taskImageLinks->forTask($pickup, Argument::any())->willReturn($links);

        $inner = $this->prophesize(NormalizerInterface::class);
        $inner->normalize($this->request, Argument::cetera())->willReturn(['tasks' => $this->request->getTaskStatuses()]);

        $normalizer = new SubcontractRequestNormalizer($taskImageLinks->reveal());
        $normalizer->setNormalizer($inner->reveal());

        $this->assertSame([
            [
                'ref' => 'a.coopcycle.org/tasks/1',
                'status' => 'DONE',
                'at' => '2026-12-07T10:20:00+01:00',
                'notes' => 'Two pallets',
                'contactName' => 'Jane Doe',
                'images' => $links,
            ],
            ['ref' => 'a.coopcycle.org/tasks/2', 'status' => 'TODO'],
        ], $normalizer->normalize($this->request, 'json')['tasks']);
    }

    private function notifier(): ContractorNotifier
    {
        $sent = &$this->sent;
        $bus = $this->prophesize(MessageBusInterface::class);
        $bus->dispatch(Argument::type(ContractorEvent::class))->will(function (array $args) use (&$sent) {
            $sent[] = $args[0];

            return new Envelope($args[0]);
        });

        return new ContractorNotifier($bus->reveal());
    }
}
