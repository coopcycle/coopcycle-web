<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Package;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\RequestPayloadBuilder;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sylius\Component\Currency\Context\CurrencyContextInterface;

class RequestPayloadBuilderTest extends TestCase
{
    use ProphecyTrait;

    // What B's SubcontractRequestInput expects, see docs/subcontracting.md
    const EXPECTED_TASKS = <<<JSON
    [
      {
        "ref": "a.coopcycle.org/tasks/1",
        "type": "PICKUP",
        "address": {
          "streetAddress": "24, Rue de la Paix Paris",
          "postalCode": "75002",
          "geo": { "latitude": 48.870473, "longitude": 2.331933 },
          "name": "Acme"
        },
        "before": "2026-12-07T11:00:00+01:00",
        "comments": "Ring twice"
      },
      {
        "ref": "a.coopcycle.org/tasks/2",
        "type": "DROPOFF",
        "address": {
          "streetAddress": "48, Rue de Rivoli Paris",
          "postalCode": "75004",
          "geo": { "latitude": 48.857127, "longitude": 2.354766 },
          "contactName": "John Doe",
          "telephone": "+33612345678"
        },
        "after": "2026-12-07T11:00:00+01:00",
        "before": "2026-12-07T12:00:00+01:00",
        "packages": [{ "name": "SMALL", "quantity": 2 }],
        "weight": 3000
      }
    ]
    JSON;

    public function testBuildsTheRequestFromOurTasks(): void
    {
        // SET UP THE DELIVERY
        $pickup = $this->createTask(1, Task::TYPE_PICKUP, '24, Rue de la Paix Paris', '75002', 48.870473, 2.331933);
        $pickup->getAddress()->setName('Acme');
        $pickup->setBefore(new \DateTime('2026-12-07 11:00:00'));
        $pickup->setComments('Ring twice');

        $dropoff = $this->createTask(2, Task::TYPE_DROPOFF, '48, Rue de Rivoli Paris', '75004', 48.857127, 2.354766);
        $dropoff->getAddress()->setContactName('John Doe');
        $dropoff->getAddress()->setTelephone(PhoneNumberUtil::getInstance()->parse('0612345678', 'FR'));
        $dropoff->setAfter(new \DateTime('2026-12-07 11:00:00'));
        $dropoff->setBefore(new \DateTime('2026-12-07 12:00:00'));
        $dropoff->setWeight(3000);

        $small = new Package();
        $small->setName('SMALL');
        $dropoff->setQuantityForPackage($small, 2);

        $subcontract = Subcontract::create(
            (new Subcontractor())->setName('Coop B'),
            Delivery::createWithTasks($pickup, $dropoff),
            [$pickup, $dropoff],
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('2026-12-07 09:30:00'),
        );

        // BUILD
        $currencyContext = $this->prophesize(CurrencyContextInterface::class);
        $currencyContext->getCurrencyCode()->willReturn('EUR');

        $builder = new RequestPayloadBuilder(PhoneNumberUtil::getInstance(), $currencyContext->reveal(), 'a.coopcycle.org');
        $payload = $builder->build($subcontract);

        $this->assertSame($subcontract->getId(), $payload['remoteId']);
        $this->assertSame(['a.coopcycle.org'], $payload['chain']);
        $this->assertSame(800, $payload['price']);
        $this->assertSame('EUR', $payload['currency']);
        $this->assertSame('2026-12-07T09:30:00+01:00', $payload['expiresAt']);
        $this->assertEquals(json_decode(self::EXPECTED_TASKS, true), $payload['tasks']);
    }

    private function createTask(int $id, string $type, string $streetAddress, string $postalCode, float $latitude, float $longitude): Task
    {
        $address = new Address();
        $address->setStreetAddress($streetAddress);
        $address->setPostalCode($postalCode);
        $address->setGeo(new GeoCoordinates($latitude, $longitude));

        $task = new Task();
        $task->setType($type);
        $task->setAddress($address);

        $property = new \ReflectionProperty(Task::class, 'id');
        $property->setValue($task, $id);

        return $task;
    }
}
