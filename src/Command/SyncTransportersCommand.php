<?php

namespace AppBundle\Command;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Edifact\EDIFACTMessage;
use AppBundle\Entity\Edifact\EDIFACTMessageRepository;
use AppBundle\Entity\Package;
use AppBundle\Entity\Store;
use AppBundle\Entity\Sylius\CalculateUsingPricingRules;
use AppBundle\Entity\Task;
use AppBundle\Messenger\TransactionalMessages;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\PackageMappingResolver;
use AppBundle\Service\SettingsManager;
use AppBundle\Transporter\ImportFailureNotifier;
use AppBundle\Transporter\ImportFromPoint;
use AppBundle\Transporter\RejectedFile;
use AppBundle\Transporter\ReportFromCC;
use AppBundle\Transporter\TransporterHelpers;
use AppBundle\Service\ZoneResolver;
use AppBundle\Utils\AreaFilter;
use AppBundle\Utils\PostalCodeFilter;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Exception;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\LockableTrait;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Transporter\DTO\Mesurement;
use Transporter\DTO\Point;
use Transporter\Enum\DateEventType;
use Transporter\Enum\INOVERTMessageType;
use Transporter\Enum\NameAndAddressType;
use Transporter\Enum\TransporterName;
use Transporter\Interface\TransporterParserInterface;
use Transporter\Interface\TransporterSync;
use Transporter\Transporter;
use Transporter\TransporterException;
use Transporter\TransporterImpl;
use Transporter\TransporterOptions;
use Transporter\TransporterSyncOptions;

#[AsCommand(name: 'coopcycle:transporters:sync', description: 'Synchronizes transporters')]
class SyncTransportersCommand extends Command {

    use LockableTrait;

    private string $transporter;
    private Address $HQAddress;
    private Store $store;

    private TransporterImpl $impl;

    /** @var array<string,string> */
    private array $packageMapping = [];

    // Several instances can receive the same transporter files, each one only
    // keeps the shipments of its area
    private ?AreaFilter $areaFilter = null;

    private ?string $companyLegalName;
    private ?string $companyLegalID;

    private bool $dryRun;
    private OutputInterface $output;

    public function __construct(
        private string $appName,
        private EntityManagerInterface $entityManager,
        private ParameterBagInterface $params,
        private SettingsManager $settingsManager,
        private LoggerInterface $transporterLogger,
        private ImportFromPoint $importFromPoint,
        private ReportFromCC $reportFromCC,
        private Filesystem $edifactFs,
        private DeliveryOrderManager $deliveryOrderManager,
        private PackageMappingResolver $packageMappingResolver,
        private TransactionalMessages $transactionalMessages,
        private ManagerRegistry $doctrine,
        private ImportFailureNotifier $importFailureNotifier,
        private ZoneResolver $zoneResolver,
    )
    { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('transporter', InputArgument::REQUIRED, 'Transporter name');

        $this->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Dry run mode');
        $this->addOption('retry-failed', null, InputOption::VALUE_NONE, 'Import the files of the failed folder (failedPath) again');
    }

    /**
     * @throws Exception
     */
    private function setup(TransporterName $transporter): void
    {
        $pos = explode(',', $this->settingsManager->get('latlng') ?? '');
        if (count($pos) !== 2) {
            throw new Exception('Invalid lat-lng setting');
        }

        $this->companyLegalName = $this->settingsManager->get('company_legal_name');
        if (empty($this->companyLegalName)) {
            throw new Exception('Company name not set');
        }

        $this->companyLegalID = $this->settingsManager->get('company_legal_id');
        if (empty($this->companyLegalID)) {
            throw new Exception('Company ID not set');
        }

        $this->importFromPoint->setDefaultCoordinates(new GeoCoordinates($pos[0], $pos[1]));
        $repo = $this->entityManager->getRepository(Store::class);

        /** @var ?Store $store */
        $store = $repo->findOneBy(['transporter' => $this->transporter]);
        if (is_null($store)) {
            throw new Exception(sprintf(
                'No store with transporter "%s" connected',
                $this->transporter
            ));
        }

        $address = $store->getAddress();
        if (is_null($address)) {
            throw new Exception('Store without address');
        }

        $this->impl = new TransporterImpl($transporter);

        $this->store = $store;
        $this->HQAddress = $address;

    }

    /**
     * @throws FilesystemException
     * @throws TransporterException
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $transporterName = TransporterName::from($input->getArgument('transporter'));
        $this->transporter = $transporterName->value;

        if (!$this->lock(sprintf(
            '%s_%s_%s.lock',
            $this->appName,
            $this->getName(),
            $this->transporter
        ))) {
            $output->writeln('The command is already running in another process.');
            $this->transporterLogger->warning('The command is already running in another process.',
                ['transporter' => $this->transporter]
            );
            return Command::FAILURE;
        }

        $this->output = $output;
        $this->dryRun = $input->getOption('dry-run');

        try {
            $this->setup($transporterName);
        } catch (Exception $e) {
            $this->transporterLogger->warning(
                sprintf('Failed to setup transporter %s: %s', $this->transporter, $e->getMessage()),
                ['transporter' => $this->transporter]
            );
            throw $e;
        }

        try {
            $config = $this->params->get('transporters_config');
            if (!($config[$this->transporter]['enabled'] ?? false)) {
                $this->transporterLogger->warning(
                    sprintf('%s is not configured or enabled', $this->transporter),
                    ['transporter' => $this->transporter]
                );
                throw new Exception(sprintf('%s is not configured or enabled', $this->transporter));
            }
            $config = $config[$this->transporter];

            $this->packageMapping = $config['package_mapping'] ?? [];
            $this->importFromPoint->setPackageMapping(
                $this->resolvePackageMapping($this->packageMapping, $this->transporter, $this->store)
            );
            $this->areaFilter = $this->createAreaFilter($config, $output);

            // Coops sharing a transporter contract must all report as the same sub-contractor
            if (isset($config['sender_legal_name']) !== isset($config['sender_legal_id'])) {
                throw new Exception('sender_legal_name and sender_legal_id must be set together');
            }
            if (isset($config['sender_legal_name'])) {
                $this->companyLegalName = $config['sender_legal_name'];
                $this->companyLegalID = (string) $config['sender_legal_id'];
                $message = sprintf('Reporting as %s (%s)', $this->companyLegalName, $this->companyLegalID);
                $output->writeln($message);
                $this->transporterLogger->info($message, ['transporter' => $this->transporter]);
            }

            if (isset($config['sync']['uri'])) {
                $inFs = $outFs = $this->initTransporterSyncOptions($config['sync']);
            }
            elseif (isset($config['sync']['in']) && isset($config['sync']['out'])) {
                $inFs = $this->initTransporterSyncOptions($config['sync']['in']);
                $outFs = $this->initTransporterSyncOptions($config['sync']['out']);
            } else {
                $this->transporterLogger->critical(
                    'Sync not configured',
                    ['transporter' => $this->transporter]
                );
                return Command::FAILURE;
            }

            $opts = new TransporterOptions(
                $transporterName,
                $this->companyLegalName, $this->companyLegalID,
                $config['legal_name'], $config['legal_id'],
                $outFs, $inFs
            );

            /** @var TransporterSync $sync */
            $sync = new ($this->impl->sync)($opts);

            if ($this->dryRun) {
                $output->writeln("Dry run mode, nothing will be imported");
            }

            $retryFailed = (bool) $input->getOption('retry-failed');
            if ($retryFailed) {
                if (is_null($inFs->getFailedPath())) {
                    $message = sprintf('No failedPath configured for %s, nothing to retry', $this->transporter);
                    $this->transporterLogger->warning($message, ['transporter' => $this->transporter]);
                    throw new Exception($message);
                }
                $output->writeln("Retrying the files of the failed folder");
            }

            $this->transporterLogger->info(
                sprintf(
                    'Syncing %s with %s',
                    $this->appName,
                    $this->transporter
                ),
                ['transporter' => $this->transporter]
            );

            try {
                $rejected = $this->importAllTasks($sync, $retryFailed);
            } catch (Exception $e) {
                $this->transporterLogger->critical(
                    sprintf(
                        'Failed to import tasks: %s',
                        $e->getMessage()
                    ),
                    ['transporter' => $this->transporter]
                );
                throw $e;
            }

            if (!$this->dryRun) {
                $this->importFailureNotifier->notify($this->transporter, $rejected);
            }

            // If a flush failure closed the EntityManager during the import,
            // it can no longer be used to build/persist reports. Skip reporting
            // for this run; it will be picked up on the next one.
            if (!$this->entityManager->isOpen()) {
                $this->transporterLogger->warning(
                    'Skipping report sending: EntityManager was closed during import',
                    ['transporter' => $this->transporter]
                );
                return Command::FAILURE;
            }

            try {
                $this->sendReports($sync, $opts);
            } catch (Exception $e) {
                $this->transporterLogger->critical(
                    sprintf(
                        'Failed to send reports: %s',
                        $e->getMessage()
                    ),
                    ['transporter' => $this->transporter]
                );
                throw $e;
            }

            // The reports were still sent, but a rejected file needs someone to look at it
            return empty($rejected) ? Command::SUCCESS : Command::FAILURE;
        } finally {
            $this->release();
        }
    }

    /**
     * @throws FilesystemException
     */
    private function sendReports(TransporterSync $sync, TransporterOptions $opts): void
    {
        /** @var EDIFACTMessageRepository $repo */
        $repo = $this->entityManager->getRepository(EDIFACTMessage::class);

        if (!$this->dryRun) {
            $this->reportFromCC->scheduleMissingPods($repo->getUnsynced($this->transporter));
        }

        $unsynced = $repo->getUnsynced($this->transporter);
        if (count($unsynced) === 0) {
            $this->output->writeln("No messages to send");
            $this->transporterLogger->info("No messages to send", ['transporter' => $this->transporter]);
            return;
        }

        $this->output->writeln(sprintf("%s messages to send", count($unsynced)));
        $reports = $this->reportFromCC->generateReports($unsynced, $opts);

        $content = $this->reportFromCC->buildSCONTR($reports, $opts);

        // This is the name of the file that will be stored on our S3
        $filename = sprintf(
            "REPORT-%s_%s.%s.edi", mb_strtolower($this->transporter),
            date('Y-m-d_His'), uniqid()
        );

        $this->edifactFs->write($filename, $content);
        $sync->push($content);
        $ids = array_map(fn(EDIFACTMessage $m) => $m->getId(), $unsynced);
        $repo->setSynced($ids, $filename);
        $this->entityManager->flush();
    }

    /**
     * @return array<string,RejectedFile> The rejected files, keyed by their path on the remote
     * @throws FilesystemException
     * @throws TransporterException
     * @throws Exception
     */
    private function importAllTasks(TransporterSync $sync, bool $retryFailed): array
    {
        $imported = 0;
        $skipped = 0;
        $filtered = 0;
        $rejected = [];
        $stoppedEarly = false;

        // Each file is imported in isolation so a single malformed or
        // otherwise unimportable file cannot abort the whole batch.
        foreach ($retryFailed ? $sync->pullFailed() : $sync->pull() as $path => $content) {
            try {
                [$imp, $skp, $flt] = $this->importFileContent($content);
                $imported += $imp;
                $skipped += $skp;
                $filtered += $flt;
            } catch (\Throwable $e) {
                // Set aside by flush(), in the failed folder (retried with --retry-failed),
                // or left where it is without one (retried on the next run)
                $rejected[$path] = new RejectedFile((string) $path, $e->getMessage(), $content);
                $this->output->writeln(sprintf(
                    '<error>Rejected file "%s": %s</error>',
                    $path, $e->getMessage()
                ));
                $this->transporterLogger->critical(
                    sprintf('Rejected EDIFACT file "%s": %s', $path, $e->getMessage()),
                    ['transporter' => $this->transporter, 'exception' => $e]
                );

                // Most failures (parse, geocoding, validation) happen before any
                // DB write, and a shipment that fails while being saved is rolled
                // back with a fresh EntityManager (see persistShipment()), so we
                // just move on to the next file. Should the EntityManager still
                // be closed, it cannot be reused; in that case stop early.
                if (!$this->entityManager->isOpen()) {
                    $this->output->writeln('<error>Database session closed after a failure; stopping early. Remaining files will be retried on the next run.</error>');
                    $this->transporterLogger->error(
                        'EntityManager closed after a failure; stopping import early',
                        ['transporter' => $this->transporter]
                    );
                    $stoppedEarly = true;
                    break;
                }
            }
        }

        if ($stoppedEarly) {
            // The files not processed yet aren't rejected: keep them all, the
            // next run skips what already landed (dedup on reference)
            $this->transporterLogger->warning(
                'Import stopped early, all files kept on the remote for retry',
                ['transporter' => $this->transporter]
            );
        } else {
            $this->output->writeln("Remove files to acknowledge import");
            $this->transporterLogger->info("Remove files to acknowledge import", ['transporter' => $this->transporter]);
            $sync->flush($this->dryRun, RejectedFile::reasons($rejected));
        }

        $summary = sprintf(
            'Done syncing, imported %d tasks (%d already-imported, %d filtered out by area, %d file(s) failed)',
            $imported, $skipped, $filtered, count($rejected)
        );
        $this->output->writeln($summary);
        $this->transporterLogger->info($summary, ['transporter' => $this->transporter]);

        return $rejected;
    }

    /**
     * Imports a single EDIFACT file's tasks.
     *
     * @return array{0:int,1:int,2:int} [imported, skipped, filtered]
     * @throws FilesystemException
     * @throws TransporterException
     */
    private function importFileContent(string $content): array
    {
        // Some transporters declare UNOC (ISO-8859-1) in the UNB segment but
        // actually transmit UTF-8. The EDIFACT parser then strips bytes
        // 0x80-0x9F per the UNOC charset, which shreds multi-byte UTF-8 "smart
        // punctuation" (e.g. en-dash E2 80 93 -> dangling E2) and yields
        // invalid UTF-8 that PostgreSQL rejects on insert. Normalize the
        // payload before parsing; keep $content untouched so the original bytes
        // are archived verbatim on S3 below.
        $parseable = $this->normalizeEdifactPayload($content);

        [$type, $messages] = Transporter::parse(
            $parseable,
            TransporterName::from($this->transporter)
        );

        if (count($messages) > 1) {
            $this->transporterLogger->notice(
                sprintf("%s messages to import from a single EDIFACT", count($messages)),
            );
        }

        $tasks = array_merge(...array_map(
            fn(TransporterParserInterface $message): array => $message->getTasks(),
            $messages
        ));

        // Idempotency: skip tasks already imported for this transporter
        // (e.g. a file retried after a failure, or a resend of the same consignment).
        // Kept up to date below, for a reference sent twice in the same file.
        $known = [];
        if (!$this->dryRun) {
            /** @var EDIFACTMessageRepository $ediRepo */
            $ediRepo = $this->entityManager->getRepository(EDIFACTMessage::class);
            $references = array_map(fn(Point $task): string => $task->getId(), $tasks);
            $known = array_fill_keys($ediRepo->findInboundReferences($references, $this->transporter), true);
        }

        $skipped = 0;
        $new = [];
        foreach ($tasks as $task) {
            if (isset($known[$task->getId()])) {
                $skipped++;
                $this->transporterLogger->info(
                    sprintf('Task %s already imported, skipping', $task->getId()),
                    ['transporter' => $this->transporter]
                );
                continue;
            }
            $new[] = $task;
            $known[$task->getId()] = true;
        }

        // Nothing new: the file was already archived when its tasks were imported
        if (empty($new)) {
            return [0, $skipped, 0];
        }

        $filename = sprintf(
            "%s-%s_%s.%s.edi",
            mb_strtoupper($type->value),
            mb_strtolower($this->transporter),
            date('Y-m-d_His'), uniqid()
        );

        if (!$this->dryRun) {
            $this->edifactFs->write($filename, $content);
        }

        $imported = 0;
        $filtered = 0;
        foreach ($new as $task) {
            $edifactMessage = $this->storeInboundEdi($task, $filename);
            if ($this->importTask($task, $edifactMessage)) {
                $imported++;
            } else {
                $filtered++;
            }
        }

        return [$imported, $skipped, $filtered];
    }

    private function importTask(Point $point, EDIFACTMessage $edi): bool {
        return match($point->getType()) {
            INOVERTMessageType::SCONTR => $this->importScontrTask($point, $edi),
            INOVERTMessageType::PICKUP => $this->importPickupTask($point, $edi),
            INOVERTMessageType::DISPOR => $this->importDisporTask($point, $edi),
        };
    }

    private function importDisporTask(Point $point, EDIFACTMessage $edi): bool {
        return $this->importScontrTask($point, $edi);
    }

    private function importScontrTask(Point $point, EDIFACTMessage $edi): bool {
        if ($this->output->isVerbose()) {
            $this->debugPoint($point);
        }

        // PICKUP SETUP
        $pickup = $this->importFromPoint
            ->buildScontr2PickupTask($this->HQAddress->clone(), $edi);
        $pickup->setComments($this->importFromPoint->dangerousGoodsWarning($point));

        // DROPOFF SETUP
        $dropoff = $this->importFromPoint->import($point, $edi);
        if (!$this->isInArea($dropoff, $point)) {
            return false;
        }

        $pickup->setNext($dropoff);
        $dropoff->setPrevious($pickup);

        [$pickupAfter, $pickupBefore] = $this->resolveDeliveryWindow($point);
        $pickup->setAfter($pickupAfter);
        $pickup->setBefore($pickupBefore);
        $dropoff->setAfter($pickupAfter);
        $dropoff->setBefore($pickupBefore);

        // DELIVERY SETUP
        $delivery = new Delivery();
        $delivery->setTasks([$pickup, $dropoff]);
        $delivery->setStore($this->store);
        $delivery->setExternalReference($point->getId());

        if (!$this->dryRun) {
            $this->persistShipment($delivery, $edi, $dropoff);
        }

        return true;
    }

    /**
     * Saves a shipment and creates its order in one transaction. Otherwise a
     * failure creating the order leaves the delivery and its inbound EDIFACT
     * message behind, and the retry skips the shipment as already imported.
     * The live updates and notifications only go out once it is committed.
     */
    private function persistShipment(Delivery $delivery, EDIFACTMessage $edi, Task $imported): void
    {
        try {
            $this->transactionalMessages->run(
                fn() => $this->entityManager->wrapInTransaction(function () use ($delivery, $edi, $imported) {
                    $this->entityManager->persist($edi);
                    foreach ($delivery->getTasks() as $task) {
                        $this->entityManager->persist($task);
                    }
                    $this->entityManager->persist($delivery);
                    $this->createOrderForDelivery($delivery);
                    $this->importFromPoint->reportAddressIssue($imported);
                })
            );
        } catch (\Throwable $e) {
            $this->resetEntityManager();
            throw $e;
        }
    }

    /**
     * A rolled back transaction closes the EntityManager, and leaves what it
     * loaded detached: load again what the next shipments are linked to.
     */
    private function resetEntityManager(): void
    {
        $this->doctrine->resetManager();

        /** @var Store $store */
        $store = $this->entityManager->find(Store::class, $this->store->getId());
        $this->store = $store;
        $this->HQAddress = $store->getAddress();

        $this->importFromPoint->setPackageMapping(
            $this->resolvePackageMapping($this->packageMapping, $this->transporter, $this->store)
        );
    }

    private function createOrderForDelivery(Delivery $delivery): void {
        $this->deliveryOrderManager->createOrder($delivery, [
            'pricingStrategy' => new CalculateUsingPricingRules(),
        ]);
    }

    private function importPickupTask(Point $point, EDIFACTMessage $edi): bool {
        if ($this->output->isVerbose()) {
            $this->debugPoint($point);
        }

        // PICKUP SETUP
        $pickup = $this->importFromPoint->import($point, $edi);
        if (!$this->isInArea($pickup, $point)) {
            return false;
        }

        // DROPOFF SETUP
        $dropoff = $this->importFromPoint
            ->buildPickup2DropoffTask($this->HQAddress->clone(), $edi);
        $dropoff->setComments($this->importFromPoint->dangerousGoodsWarning($point));

        $pickup->setNext($dropoff);
        $dropoff->setPrevious($pickup);

        [$pickupAfter, $pickupBefore] = $this->resolveDeliveryWindow($point);
        $pickup->setAfter($pickupAfter);
        $pickup->setBefore($pickupBefore);
        $dropoff->setAfter($pickupAfter);
        $dropoff->setBefore($pickupBefore);

        // DELIVERY SETUP
        $delivery = new Delivery();
        $delivery->setTasks([$pickup, $dropoff]);
        $delivery->setStore($this->store);
        $delivery->setExternalReference($point->getId());

        if (!$this->dryRun) {
            $this->persistShipment($delivery, $edi, $pickup);
        }

        return true;
    }

    /**
     * The zones and postal codes of the config. A zone that doesn't exist
     * stops the sync: the files of filtered out shipments are acknowledged
     * anyway, so a wrong filter would lose the coop's shipments for good.
     *
     * @param array<string,mixed> $config
     */
    private function createAreaFilter(array $config, OutputInterface $output): AreaFilter
    {
        $context = ['transporter' => $this->transporter];

        $zoneIris = $config['zones'] ?? [];
        $zones = $this->zoneResolver->resolve($zoneIris, $this->transporterLogger, $context);
        if (count($zones) !== count($zoneIris)) {
            throw new Exception(sprintf('Some zones of the %s config do not exist: %s', $this->transporter, implode(', ', $zoneIris)));
        }

        $postalCodeFilter = new PostalCodeFilter($config['postal_codes'] ?? []);

        // Makes a typo in the config key visible: no line, no filter
        $messages = array_filter([
            empty($zoneIris) ? null : sprintf('Zone filter active: %s', implode(', ', $zoneIris)),
            $postalCodeFilter->isEnabled() ? sprintf('Postal code filter active: %s', implode(', ', $postalCodeFilter->getPrefixes())) : null,
        ]);
        foreach ($messages as $message) {
            $output->writeln($message);
            $this->transporterLogger->info($message, $context);
        }

        return new AreaFilter($postalCodeFilter, $zones);
    }

    private function isInArea(Task $task, Point $point): bool
    {
        if (!$this->areaFilter?->isEnabled()) {
            return true;
        }

        // Left at the default coordinates when geocoding failed: not a place
        // to check the zones with
        $geo = $this->importFromPoint->isGeocoded($task) ? $task->getAddress()->getGeo() : null;

        // The geocoded one first, the transporter often only sends the département
        $geocoded = trim($task->getAddress()->getPostalCode() ?? '');

        // The transporter's one too, in case the geocoder picked the wrong place
        $recipients = $point->getNamesAndAddresses(NameAndAddressType::RECIPIENT);
        $fromTransporter = trim(($recipients[0] ?? null)?->getPostalCode() ?? '');

        $inArea = $this->areaFilter->containsLocation($geo, $geocoded, $fromTransporter);

        // Nothing to check it with, geocoding failed: import it anyway, the
        // dispatcher reviews it from the incident
        if (is_null($inArea) || $inArea) {
            return true;
        }

        $message = sprintf(
            'Task %s filtered out by area (geocoded: "%s", transporter: "%s")',
            $point->getId(),
            $geocoded,
            $fromTransporter
        );
        $this->output->writeln(sprintf('<comment>%s</comment>', $message));
        $this->transporterLogger->info($message, ['transporter' => $this->transporter]);
        return false;
    }

    /**
     * @return array{0:\DateTime,1:\DateTime}
     */
    private function resolveDeliveryWindow(Point $point): array
    {
        $requested = $point->getDates(DateEventType::REQUESTED_DELIVERY_DATE);
        if (count($requested) > 0) {
            $carbon = Carbon::instance($requested[0]->getDate());
            return [
                $carbon->startOfDay()->toDateTime(),
                $carbon->endOfDay()->toDateTime(),
            ];
        }

        return [$this->startOfDay(), $this->endOfDay()];
    }

    private function startOfDay(): \DateTime {
        $carbon = new Carbon();
        return $carbon->startOfDay()->toDateTime();
    }

    private function endOfDay(): \DateTime {
        $carbon = new Carbon();
        return $carbon->endOfDay()->toDateTime();
    }

    private function storeInboundEdi(Point $task, string $filename): EDIFACTMessage
    {
        $messageType = match ($task->getType()) {
            INOVERTMessageType::SCONTR => EDIFACTMessage::MESSAGE_TYPE_SCONTR,
            INOVERTMessageType::PICKUP => EDIFACTMessage::MESSAGE_TYPE_PICKUP,
            INOVERTMessageType::DISPOR => EDIFACTMessage::MESSAGE_TYPE_DISPOR,
        };
        $edi = new EDIFACTMessage();
        $edi->setMessageType($messageType);
        $edi->setReference($task->getId());
        $edi->setTransporter($this->transporter);
        $edi->setDirection(EDIFACTMessage::DIRECTION_INBOUND);
        $edi->setEdifactFile($filename);
        return $edi;
    }

    /**
     * @param array<string,mixed> $config
     */
    private function initTransporterSyncOptions(array $config = []): TransporterSyncOptions
    {
        $attributes = array_diff_key(
            $config,
            array_flip(['uri', 'pushPath', 'pullPath', 'failedPath'])
        );

        $pushPath = isset($config['pushPath']) ? str_replace('`', "'", $config['pushPath']) : null;
        $pullPath = isset($config['pullPath']) ? str_replace('`', "'", $config['pullPath']) : null;
        $failedPath = isset($config['failedPath']) ? str_replace('`', "'", $config['failedPath']) : null;

        // This is used for testing purposes
        if ($config['uri'] instanceof Filesystem) {
            return new TransporterSyncOptions(
                $config['uri'],
                $attributes,
                $pushPath,
                $pullPath,
                $failedPath
            );
        }

        try {
            $fs = TransporterHelpers::parseSyncOptions($config['uri']);
        } catch (\Exception $e) {
            $this->transporterLogger->critical($e->getMessage(), ['transporter' => $this->transporter]);
            throw $e;
        }

        return new TransporterSyncOptions(
            $fs,
            $attributes,
            $pushPath,
            $pullPath,
            $failedPath
        );
    }

    /**
     * The `package_mapping` config: Transporter\Enum\ProductType case name
     * => Package IRI, e.g. "/api/packages/1".
     *
     * @param array<string,string> $mapping
     * @return array<string,Package>
     */
    private function resolvePackageMapping(array $mapping, string $transporter, Store $store): array
    {
        return $this->packageMappingResolver->resolve(
            $mapping,
            $this->transporterLogger,
            ['transporter' => $transporter],
            $store->getPackageSet()
        );
    }

    /**
     * Makes a UTF-8 EDIFACT payload safe to feed to a parser configured for
     * the UNOC (ISO-8859-1) charset.
     *
     * The parser deletes bytes 0x80-0x9F, which are exactly the continuation
     * bytes of the common UTF-8 "smart punctuation" characters. Left alone,
     * that turns e.g. an en-dash into a lone 0xE2 lead byte (invalid UTF-8).
     * We transliterate those characters to plain ASCII up-front so they
     * survive as readable text, then guarantee the result is valid UTF-8.
     *
     * Accented Latin letters (é, è, à, ...) are intentionally left untouched:
     * their UTF-8 continuation bytes are >= 0xA0 and pass through the parser
     * unharmed, so there is no reason to strip their accents.
     */
    private function normalizeEdifactPayload(string $content): string
    {
        if (mb_check_encoding($content, 'ASCII')) {
            return $content;
        }

        // Map the characters whose UTF-8 encoding contains a 0x80-0x9F byte
        // (and would therefore be mangled) to ASCII equivalents.
        $replacements = [
            "\u{2013}" => '-',   // – en-dash
            "\u{2014}" => '-',   // — em-dash
            "\u{2018}" => "'",   // ‘ left single quote
            "\u{2019}" => "'",   // ’ right single quote
            "\u{201A}" => "'",   // ‚ single low quote
            "\u{201C}" => '"',   // “ left double quote
            "\u{201D}" => '"',   // ” right double quote
            "\u{201E}" => '"',   // „ double low quote
            "\u{2026}" => '...', // … ellipsis
            "\u{2022}" => '*',   // • bullet
            "\u{20AC}" => 'EUR', // € euro sign
            "\u{00A0}" => ' ',   // non-breaking space
        ];
        $content = strtr($content, $replacements);

        // Belt and suspenders: drop any remaining byte sequence that is not
        // valid UTF-8 so a single malformed character can never abort the
        // whole import batch.
        return mb_convert_encoding($content, 'UTF-8', 'UTF-8');
    }

    private function debugPoint(Point $point): void {
        $this->output->writeln("Task ID: ".$point->getId()."\n");
        $recipients = $point->getNamesAndAddresses(NameAndAddressType::RECIPIENT);
        $recipientAddress = isset($recipients[0]) ? $recipients[0]->getAddress() : '(none)';
        $this->output->writeln("Recipient address: " . $recipientAddress);
        $this->output->write("Times: ");
        $this->output->writeln(collect($point->getDates())->map(fn($date) => $date->getEvent()->name . ' -> ' . $date->getDate()->format('d/m/Y'))->join("\n"));
        $this->output->writeln("Number of packages: " . count($point->getPackages()));
        $this->output->writeln("Total weight: " . array_sum(array_map(fn(Mesurement $p) => $p->getQuantity(), $point->getMesurements()))." kg");
        $this->output->writeln("Comments: ".$point->getComments());
        $this->output->writeln("");
    }
}
