<?php

declare(strict_types=1);

namespace AppBundle\Service;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Delivery\ImportQueue as DeliveryImportQueue;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Task;
use AppBundle\Entity\Tour;
use AppBundle\Entity\TourRepository;
use AppBundle\Exception\DeliveryImportCancelledException;
use AppBundle\Exception\DeliveryImportRolledBackException;
use AppBundle\Messenger\TransactionalMessages;
use AppBundle\Spreadsheet\DeliverySpreadsheetParser;
use AppBundle\Spreadsheet\SpreadsheetParseResult;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use League\Flysystem\Filesystem;
use Psr\Log\LoggerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Saves the deliveries of a file uploaded to the delivery imports filesystem,
 * for the import queued with it.
 *
 * Run by the worker for a file uploaded from the admin or the API (see ImportDeliveriesHandler),
 * and by `coopcycle:deliveries:import`, which waits for it to tell what was saved.
 */
class DeliveryImporter
{
    /**
     * Geocoding takes a couple of seconds per row, so this is a progress
     * update, and a chance to stop a cancelled import, every half a minute or so
     */
    const PROGRESS_EVERY_ROWS = 10;

    /**
     * A file is saved in a single transaction, and nothing it saves is let go of before
     * the end: in a worker, the orders only move from "cart" to "new" once the whole
     * message is handled (see OnDemandHandler), and need to still be managed by then.
     * Memory and time grow with each row: 1000 rows peak at about 180MB of the 256MB a
     * worker has, 2000 rows go over it and take hours.
     */
    const MAX_ROWS = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private Filesystem $deliveryImportsFilesystem,
        private DeliverySpreadsheetParser $spreadsheetParser,
        private ValidatorInterface $validator,
        private DeliveryOrderManager $deliveryOrderManager,
        private DeliveryImportStatusManager $statusManager,
        private DeliveryManager $deliveryManager,
        private LoggerInterface $logger,
        private TourRepository $tourRepository,
        private DeliveryCreatedNotifier $deliveryCreatedNotifier,
        private TranslatorInterface $translator,
        private LiveUpdatesSuspension $liveUpdatesSuspension,
        // To get a working entity manager back once a failed flush has closed it
        private ManagerRegistry $doctrine,
        private CreateIncident $createIncident,
        // The live updates, webhooks and notifications about the deliveries, once they are committed
        private TransactionalMessages $transactionalMessages,
        )
    {
    }

    /**
     * @param array<string,mixed> $options Given to the spreadsheet parser
     *
     * @return int The number of deliveries saved: all the rows of the file, or none of them,
     *             the import then marked as failed with the errors of its rows. An address
     *             that can't be geocoded is not one: the row is saved with a placeholder,
     *             and an ADDRESS_REVIEW_NEEDED incident for a dispatcher to fix it.
     *
     * @throws DeliveryImportRolledBackException Saving them failed, none of them was saved
     */
    public function import(string $filename, array $options = []): int
    {
        RemotePushNotificationManager::disable();

        // Download file locally
        $tempnam = tempnam(sys_get_temp_dir(), 'coopcycle_delivery_import');

        try {
            if (false === file_put_contents($tempnam, $this->deliveryImportsFilesystem->read($filename))) {
                $this->logger->error('Could not write temp file');
                return 0;
            }

            return $this->importFile($filename, $tempnam, $options);
        } finally {
            unlink($tempnam);
        }
    }

    /**
     * @param array<string,mixed> $options
     */
    private function importFile(string $filename, string $tempnam, array $options): int
    {
        $queue = $this->entityManager
            ->getRepository(DeliveryImportQueue::class)
            ->findOneByFilename($filename);

        if (null === $queue) {
            $this->logger->error(sprintf('Could not find job for filename %s', $filename));
            return 0;
        }

        $store = $queue->getStore();

        // The transport hands a message out again when it has not been acknowledged
        // after an hour, which a large file easily takes: without this, a second
        // worker would import the same file alongside the first one.
        // A message retried after an error was put back to pending, see DeliveryImportFailureSubscriber.
        if (DeliveryImportQueue::STATUS_PENDING !== $queue->getStatus()) {
            $this->logger->info(
                sprintf('Not importing deliveries from %s, the import is %s', $filename, $queue->getStatus()),
                ['store_id' => $store->getId()]
            );
            return 0;
        }

        $this->statusManager->started($queue);

        // Checked on the mapping screen too, but not for a file sent through the API
        if ($this->isTooLarge($tempnam)) {
            $this->logger->info(
                sprintf('Not importing deliveries from %s, the file has more than %d rows', $filename, self::MAX_ROWS),
                ['store_id' => $store->getId()]
            );
            $this->statusManager->failed($queue, DeliveryImportStatusManager::errorForWholeImport(
                $this->translator->trans('deliveries.imports.too_many_rows', ['%max%' => self::MAX_ROWS])
            ));
            return 0;
        }

        try {
            $result = $this->spreadsheetParser->parse($tempnam, array_merge(
                $options,
                // Picked on the mapping screen. An import without one, from the API or
                // sent before the mapping screen existed, is read by its header names.
                is_null($queue->getColumnMapping()) ? [] : ['column_mapping' => $queue->getColumnMapping()],
                [
                    'on_row' => fn (int $processedRows, int $totalRows, int $errorRows)
                        => $this->onRow($queue, $processedRows, $totalRows, $errorRows),
                ]
            ));

            // It is only checked every few rows while reading the file: check once more,
            // in the same statement that makes the import impossible to cancel from now on
            if (!$this->statusManager->saving($queue)) {
                throw new DeliveryImportCancelledException(sprintf('The import of %s was cancelled', $queue->getFilename()));
            }
        } catch (DeliveryImportCancelledException $e) {
            $this->logger->info(
                sprintf('Stopped importing deliveries from %s after %d rows, the import was cancelled', $filename, $queue->getProcessedRows()),
                ['store_id' => $store->getId()]
            );
            // Already written by the admin, but this import may have reported its progress
            // with the status it had in memory since: tell the admin the last word
            $this->statusManager->cancelled($queue);
            return 0;
        }

        // A row left out would be imported again with the others once fixed, and created twice:
        // a file is imported whole, or not at all
        if ($result->hasErrors() || $this->hasInvalidDeliveries($result)) {
            $this->logger->info(
                sprintf('Not importing deliveries from %s, %d rows are in error', $filename, count($result->getErrors())),
                ['store_id' => $store->getId()]
            );

            if (!is_null($queue->getTotalRows())) {
                $queue->setProgress($queue->getProcessedRows(), $queue->getTotalRows(), count($result->getErrors()));
            }
            $this->statusManager->failed($queue, $result->getNormalizedErrors());

            return 0;
        }

        // A single recap notification once the import is committed, rather than one per delivery
        $this->deliveryCreatedNotifier->startBatch();

        // All the rows are saved in a single transaction, so that a failure (a deadlock, say)
        // doesn't leave the file half imported. The orders only move from "cart" to "new" once
        // the whole message is handled (see OnDemandHandler): those of a partial import stayed
        // in "cart", and could not be cancelled.
        // It only starts now: what was written while reading the file, the progress above all,
        // has to be seen by the admin as it goes.
        $this->entityManager->beginTransaction();

        // The row being saved, for the error to point at when saving fails
        $rowNumber = null;

        try {
            // A live update per task and per tour is a dozen calls to Centrifugo per line,
            // while the transaction is open: the board reloads once, when it's saved
            // Not an arrow function, which would get a copy of $rowNumber.
            // The messages about the incidents of the addresses to review are held until it's committed.
            $deliveries = $this->transactionalMessages->run(function () use ($queue, $result, &$rowNumber) {
                $deliveries = $this->liveUpdatesSuspension->during(function () use ($queue, $result, &$rowNumber) {
                    return $this->saveDeliveries($queue, $result, $rowNumber);
                });

                $this->entityManager->commit();

                return $deliveries;
            });
        } catch (\Throwable $e) {
            $this->logger->error(
                sprintf('Importing deliveries from %s failed on row %s, nothing was imported: %s', $filename, $rowNumber ?? '?', $e->getMessage()),
                ['store_id' => $store->getId()]
            );

            $this->rollBack($filename, $rowNumber ?? array_key_first($result->getData()));

            // The deliveries they were about are rolled back
            $this->deliveryCreatedNotifier->abortBatch();

            throw new DeliveryImportRolledBackException(
                sprintf('Importing deliveries from %s failed: %s', $filename, $e->getMessage()), 0, $e
            );
        }

        // Committed: the import is over, whatever fails from now on
        $this->afterCommit($queue, 'marking the import as completed', function () use ($queue) {
            $this->statusManager->completed($queue);
        });

        $this->afterCommit($queue, 'telling about the deliveries', function () use ($queue, $deliveries) {
            $this->deliveryCreatedNotifier->endBatch();

            $dates = $this->datesOf($deliveries);
            if (!empty($dates)) {
                $this->statusManager->saved($queue, $dates);
            }
        });

        return count($deliveries);
    }

    /**
     * Runs a step once the deliveries are committed. An error is logged rather than thrown:
     * failing the message would have it retried, and the import put back in line for it
     * (see DeliveryImportFailureSubscriber), the whole file imported a second time.
     */
    private function afterCommit(DeliveryImportQueue $queue, string $step, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            $this->logger->error(
                sprintf('The deliveries from %s are imported, but %s failed: %s', $queue->getFilename(), $step, $e->getMessage()),
                ['store_id' => $queue->getStore()->getId()]
            );
        }
    }

    /**
     * Checked on every row before any is saved, for the errors of all of them to be listed
     *
     * @return bool whether a row failed validation, its errors added to the result
     */
    private function hasInvalidDeliveries(SpreadsheetParseResult $result): bool
    {
        foreach ($result->getData() as $rowNumber => $deliveryImportData) {
            foreach ($this->validator->validate($deliveryImportData['delivery']) as $violation) {
                if ($violation->getInvalidValue() instanceof \Stringable) {
                    $errorMessage = sprintf('%s %s: %s', $violation->getPropertyPath(), $violation->getMessage(), (string) $violation->getInvalidValue());
                } else {
                    $errorMessage = sprintf('%s %s', $violation->getPropertyPath(), $violation->getMessage());
                }
                $result->addErrorToRow($rowNumber, $errorMessage);
            }
        }

        return $result->hasErrors();
    }

    /**
     * @param ?int $rowNumber set to the row being saved, for the error to point at if it fails
     *
     * @return Delivery[] the deliveries saved, one per row
     */
    private function saveDeliveries(DeliveryImportQueue $queue, SpreadsheetParseResult $result, ?int &$rowNumber): array
    {
        $store = $queue->getStore();

        $saved = [];

        foreach ($result->getData() as $rowNumber => $deliveryImportData) {

            $delivery = $deliveryImportData['delivery'];

            $this->deliveryManager->setDefaults($delivery);

            // To find the deliveries that came from a file
            $delivery->setMetadata('delivery_import_id', $queue->getId());

            $store->addDelivery($delivery);
            $this->entityManager->persist($delivery);

            // When no rule matches, the order gets a placeholder price of 0
            // and an incident for a dispatcher to review it, as with the API.
            // The delivery is imported anyway: without an order, it could never be priced.
            $this->deliveryOrderManager->createOrder($delivery);

            if ($deliveryImportData['tourName']) {
                foreach ($delivery->getTasks() as $task) {
                    $tourName = $deliveryImportData['tourName'];
                    $date = $task->getAfter();
                    $tour = $this->tourRepository->findByNameAndDate($tourName, $date);

                    if (is_null($tour)) {
                        $tour = new Tour();
                        $tour->setName($tourName);
                        $tour->setDate($date);
                        $this->entityManager->persist($tour);
                        $this->entityManager->flush();
                    }

                    $tour->addTask($task);
                }
            }

            // The order is flushed while it's created, not what comes after it: flushed with
            // the next row, a failure would point at that row
            $this->entityManager->flush();

            foreach ($deliveryImportData['addressReviews'] ?? [] as [$task, $streetAddress]) {
                $this->reportAddressReview($queue, $rowNumber, $task, $streetAddress);
            }

            $saved[] = $delivery;
        }

        return $saved;
    }

    /**
     * As AppBundle\Transporter\ImportFromPoint does for a transporter's: the task is saved
     * with a placeholder, for a dispatcher to fix it from the incident.
     *
     * TODO: Close the incident once the task address is fixed, as for transporters.
     */
    private function reportAddressReview(DeliveryImportQueue $queue, int $rowNumber, Task $task, string $streetAddress): void
    {
        $incident = new Incident();
        $incident->setTask($task);
        $incident->setFailureReasonCode('ADDRESS_REVIEW_NEEDED');
        $incident->setPriority(Incident::PRIORITY_HIGH);
        $incident->setTitle($this->translator->trans('deliveries.imports.address_review.title', [
            '%address%' => $streetAddress,
        ]));
        $incident->setDescription($this->translator->trans('deliveries.imports.address_review.not_found', [
            '%address%' => $streetAddress,
            // The rows are counted from the first under the header, the file's lines from the header
            '%row%' => $rowNumber + 1,
            '%filename%' => $queue->getFilename(),
        ]));
        // To start from on the incident page, as the address sent by a transporter
        $incident->setMetadata([['imported_address' => $streetAddress]]);

        ($this->createIncident)($incident, null);
    }

    /**
     * @param Delivery[] $deliveries
     *
     * @return string[] the days their tasks are on, as Y-m-d
     */
    private function datesOf(array $deliveries): array
    {
        $dates = [];
        foreach ($deliveries as $delivery) {
            foreach ($delivery->getTasks() as $task) {
                foreach ([$task->getAfter(), $task->getBefore()] as $date) {
                    if (!is_null($date)) {
                        $dates[$date->format('Y-m-d')] = true;
                    }
                }
            }
        }

        $dates = array_keys($dates);
        sort($dates);

        return $dates;
    }

    private function rollBack(string $filename, ?int $rowNumber): void
    {
        $connection = $this->entityManager->getConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        // A failed flush closes the entity manager. Otherwise, it still holds the entities rolled back.
        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();
        } else {
            $this->doctrine->resetManager();
        }

        /** @var ?DeliveryImportQueue $queue */
        $queue = $this->doctrine->getManager()
            ->getRepository(DeliveryImportQueue::class)
            ->findOneBy(['filename' => $filename]);

        if (is_null($queue)) {
            return;
        }

        $errors = is_null($rowNumber) ? [] : [[
            'row' => $rowNumber,
            'errors' => [$this->translator->trans('deliveries.imports.error.rolled_back')],
        ]];

        $this->statusManager->failed($queue, $errors);
    }

    /**
     * @throws \Exception the file can not be read
     */
    private function isTooLarge(string $filename): bool
    {
        return $this->spreadsheetParser->countDataRows($filename, self::MAX_ROWS) > self::MAX_ROWS;
    }

    private function onRow(DeliveryImportQueue $queue, int $processedRows, int $totalRows, int $errorRows): void
    {
        $isFirstOrLastRow = 1 === $processedRows || $totalRows === $processedRows;

        if (!$isFirstOrLastRow && 0 !== $processedRows % self::PROGRESS_EVERY_ROWS) {
            return;
        }

        // Before reporting, as the report carries the status this import has in memory,
        // which would show a cancelled import as running again in the admin
        $this->stopIfCancelled($queue);

        $this->statusManager->progress($queue, $processedRows, $totalRows, $errorRows);
    }

    /**
     * @throws DeliveryImportCancelledException
     */
    private function stopIfCancelled(DeliveryImportQueue $queue): void
    {
        if ($this->statusManager->isCancelled($queue)) {
            throw new DeliveryImportCancelledException(sprintf('The import of %s was cancelled', $queue->getFilename()));
        }
    }
}
