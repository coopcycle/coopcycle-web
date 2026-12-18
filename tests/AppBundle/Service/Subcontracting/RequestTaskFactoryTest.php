<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Package;
use AppBundle\Entity\PackageRepository;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\RequestTaskFactory;
use Doctrine\ORM\EntityManagerInterface;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;

class RequestTaskFactoryTest extends TestCase
{
    use ProphecyTrait;

    private Store $store;
    private RequestTaskFactory $factory;

    public function setUp(): void
    {
        $this->store = new Store();

        $small = new Package();
        $small->setName('SMALL');

        $packageRepository = $this->prophesize(PackageRepository::class);
        $packageRepository->findOneByNameAndStore('SMALL', $this->store)->willReturn($small);
        $packageRepository->findOneByNameAndStore('PALLET', $this->store)->willReturn(null);

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(Package::class)->willReturn($packageRepository->reveal());

        $this->factory = new RequestTaskFactory(
            $entityManager->reveal(),
            PhoneNumberUtil::getInstance(),
            new NullLogger(),
            'fr'
        );
    }

    public function testCreatesTasksFromThePayload(): void
    {
        $tasks = $this->factory->createTasks($this->createRequest([
            [
                'ref' => 'a.coopcycle.org/tasks/1',
                'type' => 'PICKUP',
                'address' => [
                    'streetAddress' => '24, Rue de la Paix Paris',
                    'geo' => ['latitude' => 48.870473, 'longitude' => 2.331933],
                ],
                'before' => '2026-12-07T11:00:00+01:00',
            ],
            [
                'ref' => 'a.coopcycle.org/tasks/2',
                'type' => 'DROPOFF',
                'address' => [
                    'streetAddress' => '48, Rue de Rivoli Paris',
                    'postalCode' => '75004',
                    'geo' => ['latitude' => 48.857127, 'longitude' => 2.354766],
                    'contactName' => 'John Doe',
                    'telephone' => '+33612345678',
                ],
                'after' => '2026-12-07T11:00:00+01:00',
                'before' => '2026-12-07T12:00:00+01:00',
                'comments' => 'Ring twice',
                'packages' => [
                    ['name' => 'SMALL', 'quantity' => 2],
                    ['name' => 'PALLET', 'quantity' => 1],
                ],
                'weight' => 3000,
                'barcodes' => ['676702A128076', 'DBS-0042'],
            ],
        ]));

        $this->assertCount(2, $tasks);

        [$pickup, $dropoff] = $tasks;

        $this->assertSame(Task::TYPE_PICKUP, $pickup->getType());
        $this->assertSame(['subcontract_ref' => 'a.coopcycle.org/tasks/1'], $pickup->getMetadata());
        $this->assertNull($pickup->getAfter());

        $this->assertSame(Task::TYPE_DROPOFF, $dropoff->getType());
        $this->assertSame('75004', $dropoff->getAddress()->getPostalCode());
        $this->assertSame('John Doe', $dropoff->getAddress()->getContactName());
        $this->assertSame('+33612345678', PhoneNumberUtil::getInstance()->format($dropoff->getAddress()->getTelephone(), PhoneNumberFormat::E164));
        $this->assertEquals(new \DateTime('2026-12-07T12:00:00+01:00'), $dropoff->getBefore());
        $this->assertSame(date_default_timezone_get(), $dropoff->getBefore()->getTimezone()->getName());
        $this->assertSame(3000, $dropoff->getWeight());
        // Our couriers scan the contractor's labels
        $this->assertSame(['676702A128076', 'DBS-0042'], $dropoff->getMetadata()['contractor_barcodes']);

        $this->assertCount(1, $dropoff->getPackages());
        $this->assertSame('SMALL', $dropoff->getPackages()->first()->getPackage()->getName());
        $this->assertSame(2, $dropoff->getPackages()->first()->getQuantity());

        // We don't have that package: the courier still has to know
        $this->assertSame("Ring twice\n\n1 × PALLET", $dropoff->getComments());
    }

    private function createRequest(array $tasks): SubcontractRequest
    {
        $contractor = (new Contractor())->setStore($this->store);

        return SubcontractRequest::create(
            $contractor,
            '0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01',
            ['tasks' => $tasks],
            1000,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07T09:30:00+01:00'),
        );
    }
}
