<?php

declare(strict_types=1);

namespace Tests\AppBundle\Action\Delivery;

use AppBundle\Action\Delivery\ImportQueueRedownload;
use AppBundle\Entity\Delivery\ImportQueue as DeliveryImportQueue;
use AppBundle\Entity\Store;
use AppBundle\Spreadsheet\DeliverySpreadsheetParser;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * A file whose template keeps a line describing each column under its header: that line
 * failed the checks made before geocoding, and the whole file was rejected. Downloading
 * its rows in error gave back that line alone, and importing it again imported nothing.
 */
class ImportQueueRedownloadTest extends TestCase
{
    use ProphecyTrait;

    const RAW_DATA = [
        ['pickup.address', 'pickup.timeslot', 'dropoff.address', 'dropoff.timeslot'],
        ['0', 'Data i franja de recollida', "Adreça d'entrega (tipus de via, num i CP població)", "Data i franja d'entrega"],
        ['Carrer de Llull 72 08005 Barcelona', '2026-11-30 09:00 - 2026-11-30 10:00', 'Carrer de Sants 79 08014 Barcelona', '2026-11-30 10:00 - 2026-11-30 12:00'],
        ['Carrer de Llull 72 08005 Barcelona', '2026-11-30 09:00 - 2026-11-30 10:00', 'Gran Via 600 08007 Barcelona', '2026-11-30 10:00 - 2026-11-30 12:00'],
    ];

    private function createQueue(string $status, array $errors): DeliveryImportQueue
    {
        $queue = new DeliveryImportQueue();
        $queue->setStore(new Store());
        $queue->setFilename('deliveries.csv');
        $queue->setStatus($status);
        $queue->setErrors($errors);

        return $queue;
    }

    private function redownload(DeliveryImportQueue $queue): array
    {
        $parser = $this->prophesize(DeliverySpreadsheetParser::class);
        $parser->toRawData(Argument::any())->willReturn(self::RAW_DATA);

        $action = new ImportQueueRedownload(new Filesystem(new InMemoryFilesystemAdapter()), $parser->reveal());

        $lines = array_filter(explode("\n", $action($queue)->getContent()));

        return array_values(array_map(fn (string $line) => str_getcsv($line), $lines));
    }

    /**
     * A file is imported whole or not at all: importing its rows in error alone would leave out the others
     */
    public function testTheWholeFileOfAFailedImport(): void
    {
        $queue = $this->createQueue(DeliveryImportQueue::STATUS_FAILED, [
            ['row' => 1, 'errors' => ['Rango de tiempo "Data i franja de recollida" en pickup.timeslot no es válido']],
        ]);

        $this->assertSame(self::RAW_DATA, $this->redownload($queue));
    }
}
