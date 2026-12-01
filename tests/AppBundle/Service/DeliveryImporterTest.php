<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Delivery\ImportQueue as DeliveryImportQueue;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Store;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\TourRepository;
use AppBundle\Messenger\TransactionalMessages;
use AppBundle\Service\DeliveryImporter;
use AppBundle\Service\DeliveryCreatedNotifier;
use AppBundle\Service\DeliveryImportStatusManager;
use AppBundle\Service\DeliveryManager;
use AppBundle\Service\LiveUpdatesSuspension;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\RemotePushNotificationManager;
use AppBundle\Spreadsheet\DeliverySpreadsheetParser;
use AppBundle\Spreadsheet\SpreadsheetParseResult;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\NullLogger;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An imported delivery that matched none of the pricing rules was saved without an order,
 * so it could never be priced, and the import was marked as failed.
 */
class DeliveryImporterTest extends TestCase
{
    use ProphecyTrait;

    private LiveUpdatesSuspension $liveUpdatesSuspension;

    protected function setUp(): void
    {
        $this->liveUpdatesSuspension = new LiveUpdatesSuspension();
    }

    protected function tearDown(): void
    {
        // The importer disables push notifications for the whole process,
        // the tests running after this one expect them to be enabled
        RemotePushNotificationManager::enable();

        parent::tearDown();
    }

    public function testDeliveryWithoutPricingRuleGetsAnOrderToReview(): void
    {
        // SET UP THE QUEUE & THE FILE
        $store = new Store();

        $queue = $this->createQueue($store, 42);

        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write('deliveries.csv', 'pickup.address,dropoff.address');

        $repository = new class($queue) extends EntityRepository {
            public function __construct(private readonly DeliveryImportQueue $queue)
            {
            }

            public function findOneByFilename(string $filename): ?DeliveryImportQueue
            {
                return $filename === $this->queue->getFilename() ? $this->queue : null;
            }
        };

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(DeliveryImportQueue::class)->willReturn($repository);
        $entityManager->flush()->shouldBeCalled();
        $entityManager->beginTransaction()->will(function () {});
        $entityManager->commit()->will(function () {});

        // ONE ROW, WHATEVER ITS PRICE
        $delivery = Delivery::create();
        $delivery->setPickupRange(new \DateTime('2026-10-01 10:00'), new \DateTime('2026-10-01 10:30'));
        $delivery->setDropoffRange(new \DateTime('2026-10-01 11:00'), new \DateTime('2026-10-02 09:00'));

        $result = new SpreadsheetParseResult();
        $result->addData(2, ['delivery' => $delivery, 'tourName' => null]);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn($result);

        $validator = $this->prophesize(ValidatorInterface::class);
        $validator->validate($delivery)->willReturn(new ConstraintViolationList());

        $entityManager->persist($delivery)->shouldBeCalled();

        $options = null;
        $suspendedWhileSaving = null;
        $suspension = $this->liveUpdatesSuspension;
        $deliveryOrderManager = $this->prophesize(DeliveryOrderManager::class);
        $deliveryOrderManager
            ->createOrder($delivery, Argument::cetera())
            ->shouldBeCalledOnce()
            ->will(function (array $args) use (&$options, &$suspendedWhileSaving, $suspension) {
                $options = $args[1] ?? [];
                $suspendedWhileSaving = $suspension->isSuspended();

                return new Order();
            });

        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = new DeliveryImporter(
            $entityManager->reveal(),
            $filesystem,
            $parser->reveal(),
            $validator->reveal(),
            $deliveryOrderManager->reveal(),
            $statusManager->reveal(),
            $this->prophesize(DeliveryManager::class)->reveal(),
            new NullLogger(),
            $this->prophesize(TourRepository::class)->reveal(),
            $this->prophesize(DeliveryCreatedNotifier::class)->reveal(),
            $this->prophesize(TranslatorInterface::class)->reveal(),
            $this->liveUpdatesSuspension,
            $this->prophesize(ManagerRegistry::class)->reveal(),
            $this->prophesize(CreateIncident::class)->reveal(),
            new TransactionalMessages(new NullLogger())
        );

        $this->assertSame(1, $importer->import('deliveries.csv'));

        // A placeholder price & an incident rather than an exception
        $this->assertFalse($options['throwException'] ?? false);

        $this->assertContains($delivery, $store->getDeliveries());

        // To find the deliveries that came from this file
        $this->assertSame(42, $delivery->getMetadata()['delivery_import_id']);

        // No live update per task while saving, a single event once saved
        $this->assertTrue($suspendedWhileSaving);
        $this->assertFalse($this->liveUpdatesSuspension->isSuspended());
        $statusManager->saved($queue, ['2026-10-01', '2026-10-02'])->shouldHaveBeenCalledOnce();

        $statusManager->completed($queue)->shouldHaveBeenCalled();
        $statusManager->failed(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    private function createQueue(Store $store, int $id, string $status = DeliveryImportQueue::STATUS_PENDING): DeliveryImportQueue
    {
        $queue = new DeliveryImportQueue();
        $queue->setStore($store);
        $queue->setFilename('deliveries.csv');
        $queue->setStatus($status);

        // Set by the database
        (new \ReflectionProperty(DeliveryImportQueue::class, 'id'))->setValue($queue, $id);

        return $queue;
    }

    /**
     * The repository is an anonymous class, as findOneByFilename() is a magic method Prophecy can't double
     */
    private function createEntityManager(DeliveryImportQueue $queue)
    {
        $repository = new class($queue) extends EntityRepository {
            public function __construct(private readonly DeliveryImportQueue $queue)
            {
            }

            public function findOneByFilename(string $filename): ?DeliveryImportQueue
            {
                return $filename === $this->queue->getFilename() ? $this->queue : null;
            }
        };

        $entityManager = $this->prophesize(EntityManagerInterface::class);
        $entityManager->getRepository(DeliveryImportQueue::class)->willReturn($repository);
        $entityManager->persist(Argument::any())->willReturn(null);
        $entityManager->flush()->willReturn(null);
        $entityManager->beginTransaction()->will(function () {});
        $entityManager->commit()->will(function () {});

        return $entityManager;
    }

    /**
     * @param bool $saving whether the import can still be moved to "saving" once the file is read
     * @param bool ...$isCancelled what each cancellation check returns, in turn
     */
    private function createStatusManager(DeliveryImportQueue $queue, bool $saving, bool ...$isCancelled)
    {
        $statusManager = $this->prophesize(DeliveryImportStatusManager::class);
        $statusManager->started($queue)->will(function () {});
        $statusManager->progress($queue, Argument::cetera())->will(function () {});
        $statusManager->completed($queue)->will(function () {});
        $statusManager->failed($queue, Argument::cetera())->will(function () {});
        $statusManager->cancelled($queue)->will(function () {});
        $statusManager->saved($queue, Argument::any())->will(function () {});
        $statusManager->isCancelled($queue)->willReturn(...$isCancelled);
        $statusManager->saving($queue)->willReturn($saving);

        return $statusManager;
    }

    /**
     * @param int $rows the rows of the file that hold a value, the header row aside
     */
    private function createParser(int $rows = 1)
    {
        $parser = $this->prophesize(DeliverySpreadsheetParser::class);
        $parser->countDataRows(Argument::type('string'), DeliveryImporter::MAX_ROWS)->willReturn($rows);

        return $parser;
    }

    private function createImporter($entityManager, $parser, $statusManager, $validator = null, $deliveryOrderManager = null, $createIncident = null, $deliveryCreatedNotifier = null): DeliveryImporter
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write('deliveries.csv', 'pickup.address,dropoff.address');

        if (is_null($validator)) {
            $validator = $this->prophesize(ValidatorInterface::class);
            $validator->validate(Argument::any())->willReturn(new ConstraintViolationList());
        }

        // The keys of the messages, to tell them apart
        $translator = $this->prophesize(TranslatorInterface::class);
        $translator->trans(Argument::cetera())->will(fn (array $args) => $args[0]);

        return new DeliveryImporter(
            $entityManager->reveal(),
            $filesystem,
            $parser->reveal(),
            $validator->reveal(),
            ($deliveryOrderManager ?? $this->prophesize(DeliveryOrderManager::class))->reveal(),
            $statusManager->reveal(),
            $this->prophesize(DeliveryManager::class)->reveal(),
            new NullLogger(),
            $this->prophesize(TourRepository::class)->reveal(),
            ($deliveryCreatedNotifier ?? $this->prophesize(DeliveryCreatedNotifier::class))->reveal(),
            $translator->reveal(),
            $this->liveUpdatesSuspension,
            $this->prophesize(ManagerRegistry::class)->reveal(),
            ($createIncident ?? $this->prophesize(CreateIncident::class))->reveal(),
            new TransactionalMessages(new NullLogger())
        );
    }

    /**
     * The transport hands the message out again after an hour, while the first
     * worker is still on a large file: both used to import it.
     */
    public function testImportThatIsNotPendingIsLeftAlone(): void
    {
        foreach ([
            DeliveryImportQueue::STATUS_STARTED,
            DeliveryImportQueue::STATUS_CANCELLED,
            DeliveryImportQueue::STATUS_COMPLETED,
        ] as $status) {
            $queue = $this->createQueue(new Store(), 42, $status);

            $parser = $this->createParser();
            $statusManager = $this->prophesize(DeliveryImportStatusManager::class);

            $importer = $this->createImporter($this->createEntityManager($queue), $parser, $statusManager);
            $importer->import('deliveries.csv');

            $parser->parse(Argument::cetera())->shouldNotHaveBeenCalled();
            $statusManager->started(Argument::cetera())->shouldNotHaveBeenCalled();
            $this->assertSame($status, $queue->getStatus());
        }
    }

    public function testCancelledImportStopsBeforeAnyDeliveryIsSaved(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $entityManager = $this->createEntityManager($queue);

        // The dispatcher cancels it while the 10th row is read
        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->will(function (array $args) {
            for ($row = 1; $row <= 20; $row++) {
                $args[1]['on_row']($row, 20, 0);
            }

            return new SpreadsheetParseResult();
        });

        $statusManager = $this->createStatusManager($queue, true, false, true);

        $importer = $this->createImporter($entityManager, $parser, $statusManager);
        $importer->import('deliveries.csv');

        // Reported the 1st row, then stopped at the 10th without reporting it:
        // the report carries the status the worker has in memory, still "started"
        $statusManager->progress($queue, 1, 20, 0)->shouldHaveBeenCalledOnce();
        $statusManager->progress(Argument::cetera())->shouldHaveBeenCalledOnce();

        // The last word in the admin
        $statusManager->cancelled($queue)->shouldHaveBeenCalledOnce();

        $entityManager->persist(Argument::any())->shouldNotHaveBeenCalled();
        $entityManager->flush()->shouldNotHaveBeenCalled();
        $statusManager->completed(Argument::cetera())->shouldNotHaveBeenCalled();
        $statusManager->failed(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    /**
     * The dispatcher cancelled it after the last check made while reading the file,
     * and the worker went on saving the deliveries all the same
     */
    public function testImportCancelledOnceReadIsNotSaved(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $entityManager = $this->createEntityManager($queue);

        $delivery = Delivery::create();

        $result = new SpreadsheetParseResult();
        $result->addData(1, ['delivery' => $delivery, 'tourName' => null]);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->will(function (array $args) use ($result) {
            $args[1]['on_row'](1, 1, 0);

            return $result;
        });

        // Not cancelled yet while reading, then too late to move it to "saving"
        $statusManager = $this->createStatusManager($queue, false, false);

        $importer = $this->createImporter($entityManager, $parser, $statusManager);
        $importer->import('deliveries.csv');

        $entityManager->persist(Argument::any())->shouldNotHaveBeenCalled();
        $entityManager->flush()->shouldNotHaveBeenCalled();
        $this->assertNotContains($delivery, $store->getDeliveries());

        $statusManager->cancelled($queue)->shouldHaveBeenCalledOnce();
        $statusManager->completed(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testProgressIsReportedEveryFewRows(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $entityManager = $this->createEntityManager($queue);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->will(function (array $args) {
            for ($row = 1; $row <= 25; $row++) {
                $args[1]['on_row']($row, 25, 0);
            }

            return new SpreadsheetParseResult();
        });

        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = $this->createImporter($entityManager, $parser, $statusManager);
        $importer->import('deliveries.csv');

        // The first row, every 10th row, and the last one
        foreach ([1, 10, 20, 25] as $row) {
            $statusManager->progress($queue, $row, 25, 0)->shouldHaveBeenCalledOnce();
        }
        $statusManager->progress(Argument::cetera())->shouldHaveBeenCalledTimes(4);

        $statusManager->completed($queue)->shouldHaveBeenCalled();
    }

    /**
     * A row failing a check made before geocoding rejects the whole file
     */
    public function testFileRejectedBeforeGeocodingSavesNothing(): void
    {
        $queue = $this->createQueue(new Store(), 42);

        $entityManager = $this->createEntityManager($queue);

        // A line describing each column, under the header of the file
        $result = new SpreadsheetParseResult();
        $result->addErrorToRow(1, 'Rango de tiempo "Data i franja de recollida" en pickup.timeslot no es válido');

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn($result);

        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = $this->createImporter($entityManager, $parser, $statusManager);

        $this->assertSame(0, $importer->import('deliveries.csv'));

        $entityManager->beginTransaction()->shouldNotHaveBeenCalled();
        $statusManager->failed($queue, $result->getNormalizedErrors())->shouldHaveBeenCalledOnce();
        $statusManager->completed(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    /**
     * The rows failing validation were left out, and the others saved: importing them again
     * once fixed, along with the others of the file or not, was bound to go wrong
     */
    public function testRowFailingValidationFailsTheWholeFile(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $entityManager = $this->createEntityManager($queue);

        $valid = Delivery::create();
        $invalid = Delivery::create();

        $result = new SpreadsheetParseResult();
        $result->addData(1, ['delivery' => $valid, 'tourName' => null, 'addressReviews' => []]);
        $result->addData(2, ['delivery' => $invalid, 'tourName' => null, 'addressReviews' => []]);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn($result);

        $validator = $this->prophesize(ValidatorInterface::class);
        // By identity: two new deliveries are equal, and Prophecy merges expectations with equal arguments
        $validator->validate(Argument::that(fn ($d) => $d === $valid))->willReturn(new ConstraintViolationList());
        $validator->validate(Argument::that(fn ($d) => $d === $invalid))->willReturn(new ConstraintViolationList([
            new ConstraintViolation('This value should not be blank.', null, [], $invalid, 'pickup.address', null),
        ]));

        $deliveryOrderManager = $this->prophesize(DeliveryOrderManager::class);

        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = $this->createImporter($entityManager, $parser, $statusManager, $validator, $deliveryOrderManager);

        $this->assertSame(0, $importer->import('deliveries.csv'));

        $this->assertNotContains($valid, $store->getDeliveries());
        $entityManager->persist(Argument::any())->shouldNotHaveBeenCalled();
        $deliveryOrderManager->createOrder(Argument::cetera())->shouldNotHaveBeenCalled();

        $statusManager->failed($queue, [
            ['row' => 2, 'errors' => ['pickup.address This value should not be blank.']],
        ])->shouldHaveBeenCalledOnce();
        $statusManager->completed(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    /**
     * As for a transporter's: the task is saved with a placeholder, and the dispatcher fixes it
     * from the incident, rather than the row being left out or the import failing hours in
     */
    public function testAddressThatCantBeGeocodedIsSavedWithAnIncident(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $entityManager = $this->createEntityManager($queue);

        $delivery = Delivery::create();
        $delivery->setPickupRange(new \DateTime('2026-12-02 09:00'), new \DateTime('2026-12-02 10:00'));
        $delivery->setDropoffRange(new \DateTime('2026-12-02 10:00'), new \DateTime('2026-12-02 12:00'));

        $result = new SpreadsheetParseResult();
        $result->addData(2, [
            'delivery' => $delivery,
            'tourName' => null,
            'addressReviews' => [[$delivery->getDropoff(), 'Xqzwv Kjhplm Rrrtgh 00000 Nowhereville']],
        ]);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn($result);

        $deliveryOrderManager = $this->prophesize(DeliveryOrderManager::class);
        $deliveryOrderManager->createOrder($delivery, Argument::cetera())->willReturn(new Order());

        $incidents = [];
        $createIncident = $this->prophesize(CreateIncident::class);
        $createIncident->__invoke(Argument::type(Incident::class), null)->will(function (array $args) use (&$incidents) {
            $incidents[] = $args[0];

            return $args[0];
        });

        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = $this->createImporter($entityManager, $parser, $statusManager, null, $deliveryOrderManager, $createIncident);

        $this->assertSame(1, $importer->import('deliveries.csv'));

        $this->assertContains($delivery, $store->getDeliveries());
        $statusManager->completed($queue)->shouldHaveBeenCalled();

        $this->assertCount(1, $incidents);
        /** @var Incident $incident */
        $incident = $incidents[0];
        $this->assertSame($delivery->getDropoff(), $incident->getTask());
        $this->assertSame('ADDRESS_REVIEW_NEEDED', $incident->getFailureReasonCode());
        $this->assertSame(Incident::PRIORITY_HIGH, $incident->getPriority());
        $this->assertSame('deliveries.imports.address_review.title', $incident->getTitle());
        // To start from on the incident page
        $this->assertSame([['imported_address' => 'Xqzwv Kjhplm Rrrtgh 00000 Nowhereville']], $incident->getMetadata());
    }

    /**
     * An error once the deliveries are committed failed the message: retried, with the
     * import put back in line for it, the whole file was imported a second time
     */
    public function testFailingToMarkTheImportAsCompletedDoesNotFailIt(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $delivery = Delivery::create();
        $delivery->setPickupRange(new \DateTime('2026-12-02 09:00'), new \DateTime('2026-12-02 10:00'));
        $delivery->setDropoffRange(new \DateTime('2026-12-02 10:00'), new \DateTime('2026-12-02 12:00'));

        $result = new SpreadsheetParseResult();
        $result->addData(1, ['delivery' => $delivery, 'tourName' => null, 'addressReviews' => []]);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn($result);

        $deliveryOrderManager = $this->prophesize(DeliveryOrderManager::class);
        $deliveryOrderManager->createOrder($delivery, Argument::cetera())->willReturn(new Order());

        $statusManager = $this->createStatusManager($queue, true, false);
        $statusManager->completed($queue)->willThrow(new \RuntimeException('Connection refused'));

        $deliveryCreatedNotifier = $this->prophesize(DeliveryCreatedNotifier::class);

        $importer = $this->createImporter($this->createEntityManager($queue), $parser, $statusManager, null, $deliveryOrderManager, null, $deliveryCreatedNotifier);

        $this->assertSame(1, $importer->import('deliveries.csv'));

        // Told about all the same
        $deliveryCreatedNotifier->endBatch()->shouldHaveBeenCalledOnce();
        $statusManager->saved($queue, ['2026-12-02'])->shouldHaveBeenCalledOnce();
    }

    public function testFailingToTellAboutTheDeliveriesDoesNotFailTheImport(): void
    {
        $store = new Store();
        $queue = $this->createQueue($store, 42);

        $delivery = Delivery::create();
        $delivery->setPickupRange(new \DateTime('2026-12-02 09:00'), new \DateTime('2026-12-02 10:00'));
        $delivery->setDropoffRange(new \DateTime('2026-12-02 10:00'), new \DateTime('2026-12-02 12:00'));

        $result = new SpreadsheetParseResult();
        $result->addData(1, ['delivery' => $delivery, 'tourName' => null, 'addressReviews' => []]);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn($result);

        $deliveryOrderManager = $this->prophesize(DeliveryOrderManager::class);
        $deliveryOrderManager->createOrder($delivery, Argument::cetera())->willReturn(new Order());

        $statusManager = $this->createStatusManager($queue, true, false);

        // The recap is sent through the async transport
        $deliveryCreatedNotifier = $this->prophesize(DeliveryCreatedNotifier::class);
        $deliveryCreatedNotifier->startBatch()->will(function () {});
        $deliveryCreatedNotifier->endBatch()->willThrow(new \RuntimeException('Redis is unreachable'));

        $importer = $this->createImporter($this->createEntityManager($queue), $parser, $statusManager, null, $deliveryOrderManager, null, $deliveryCreatedNotifier);

        $this->assertSame(1, $importer->import('deliveries.csv'));

        $statusManager->completed($queue)->shouldHaveBeenCalledOnce();
    }

    /**
     * The mapping a dispatcher picked on the mapping screen is what the file is read with
     */
    public function testTheColumnMappingOfTheImportIsUsedToReadTheFile(): void
    {
        $queue = $this->createQueue(new Store(), 42);
        $queue->setColumnMapping([0 => 'pickup.address', 2 => 'dropoff.address']);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn(new SpreadsheetParseResult());

        $importer = $this->createImporter(
            $this->createEntityManager($queue),
            $parser,
            $this->createStatusManager($queue, true, false)
        );
        $importer->import('deliveries.csv');

        $parser->parse(
            Argument::type('string'),
            Argument::withEntry('column_mapping', [0 => 'pickup.address', 2 => 'dropoff.address'])
        )->shouldHaveBeenCalled();
    }

    /**
     * An import from the API, or one sent before the mapping screen existed and still in
     * the transport across the deploy, is read by the names in its header row
     */
    public function testAnImportWithoutAColumnMappingIsReadByItsHeader(): void
    {
        $queue = $this->createQueue(new Store(), 42);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn(new SpreadsheetParseResult());

        $importer = $this->createImporter(
            $this->createEntityManager($queue),
            $parser,
            $this->createStatusManager($queue, true, false)
        );
        $importer->import('deliveries.csv');

        $parser->parse(Argument::type('string'), Argument::not(Argument::withKey('column_mapping')))
            ->shouldHaveBeenCalled();
    }

    /**
     * The options the message carries are the API's own, and the queue must not undo them
     */
    public function testTheOptionsOfTheMessageSurviveTheColumnMapping(): void
    {
        $queue = $this->createQueue(new Store(), 42);
        $queue->setColumnMapping([0 => 'pickup.address']);

        $parser = $this->createParser();
        $parser->parse(Argument::type('string'), Argument::any())->willReturn(new SpreadsheetParseResult());

        $importer = $this->createImporter(
            $this->createEntityManager($queue),
            $parser,
            $this->createStatusManager($queue, true, false)
        );
        $importer->import('deliveries.csv', ['create_task_if_address_not_geocoded' => true]);

        $parser->parse(
            Argument::type('string'),
            Argument::withEntry('create_task_if_address_not_geocoded', true)
        )->shouldHaveBeenCalled();
    }

    /**
     * A file still waiting for its columns to be mapped is not one to import
     */
    public function testImportWaitingForItsColumnsToBeMappedIsLeftAlone(): void
    {
        $queue = $this->createQueue(new Store(), 42, DeliveryImportQueue::STATUS_MAPPING);

        $parser = $this->createParser();
        $statusManager = $this->prophesize(DeliveryImportStatusManager::class);

        $importer = $this->createImporter($this->createEntityManager($queue), $parser, $statusManager);
        $importer->import('deliveries.csv');

        $parser->parse(Argument::cetera())->shouldNotHaveBeenCalled();
        $statusManager->started(Argument::cetera())->shouldNotHaveBeenCalled();
        $this->assertSame(DeliveryImportQueue::STATUS_MAPPING, $queue->getStatus());
    }

    /**
     * Saving a file holds all of it in memory: a large one took a worker down,
     * and the import never got further than "pending"
     */
    public function testFileWithTooManyRowsIsNotImported(): void
    {
        $queue = $this->createQueue(new Store(), 42);

        $entityManager = $this->createEntityManager($queue);

        $parser = $this->createParser(DeliveryImporter::MAX_ROWS + 1);
        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = $this->createImporter($entityManager, $parser, $statusManager);

        $this->assertSame(0, $importer->import('deliveries.csv'));

        // Before reading the file, which is what takes the memory
        $parser->parse(Argument::cetera())->shouldNotHaveBeenCalled();
        $entityManager->beginTransaction()->shouldNotHaveBeenCalled();

        // Failed as a whole, for the admin to say why
        $statusManager->failed($queue, Argument::that(
            fn (array $errors) => 1 === count($errors) && 0 === $errors[0]['row']
        ))->shouldHaveBeenCalledOnce();
        $statusManager->completed(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testFileWithAsManyRowsAsAllowedIsImported(): void
    {
        $queue = $this->createQueue(new Store(), 42);

        $parser = $this->createParser(DeliveryImporter::MAX_ROWS);
        $parser->parse(Argument::type('string'), Argument::any())->willReturn(new SpreadsheetParseResult());

        $statusManager = $this->createStatusManager($queue, true, false);

        $importer = $this->createImporter($this->createEntityManager($queue), $parser, $statusManager);
        $importer->import('deliveries.csv');

        $parser->parse(Argument::cetera())->shouldHaveBeenCalled();
        $statusManager->completed($queue)->shouldHaveBeenCalled();
        $statusManager->failed(Argument::cetera())->shouldNotHaveBeenCalled();
    }
}
