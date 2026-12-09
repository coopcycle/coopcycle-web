<?php

namespace AppBundle\Command;

use AppBundle\Service\Shift\ShiftReportExporter;
use Doctrine\ORM\EntityManagerInterface;
use Flow\Parquet\ParquetFile\Compressions;
use Flow\Parquet\ParquetFile\Schema;
use Flow\Parquet\ParquetFile\Schema\FlatColumn;
use Flow\Parquet\Writer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LockableTrait;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Exports shift planning data, one complete snapshot per month, as Parquet.
 *
 * The files feed the shift planning reports (ClickHouse -> Cube.js) AND the
 * invoicing of shift planning, which is charged per user per month: see the
 * billing contract on ShiftReportExporter before changing any column.
 *
 * Unlike orders and tasks, this is not a watermark-based "modified since"
 * export: shifts and assignments get deleted, which such an export cannot
 * convey. Each run re-exports every month in a window around today; the
 * reporting side reads, for each (instance, month), only the rows of the
 * latest snapshot_at.
 *
 * A month keeps changing for as long as it falls within --months-before. An
 * invoice should be based on the latest snapshot taken after the month has
 * closed, and should record that snapshot_at.
 *
 * Files: {prefix}/v2/shifts/instance={app}/exported=YYYY-MM/{month}_{snapshot}.parquet
 */
#[AsCommand(name: 'coopcycle:export:shifts', description: 'Export shift planning data as monthly snapshots (reporting & billing)')]
class ExportShiftsCommand extends Command
{
    use ExportsToS3Trait;
    use LockableTrait;

    private const DATASET = 'shifts';

    public function __construct(
        private readonly string $appName,
        private readonly bool $shiftPlanningEnabled,
        private readonly ShiftReportExporter $exporter,
        private readonly EntityManagerInterface $entityManager
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addTargetOptions($this);

        $this
            ->addOption(
                'months-before', null,
                InputOption::VALUE_REQUIRED,
                'Number of past months to re-export, besides the current one',
                2
            )
            ->addOption(
                'months-after', null,
                InputOption::VALUE_REQUIRED,
                'Number of future months to export, besides the current one',
                1
            )
            ->addOption(
                'full', null,
                InputOption::VALUE_NONE,
                'Export every month from the first shift on, instead of a window around today'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // No file at all for an instance without shift planning, which is
        // also what keeps it from ever being billed for it.
        if (!$this->shiftPlanningEnabled) {
            $io->note('Shift planning is not enabled, nothing to export.');
            return Command::SUCCESS;
        }

        $lockName = sprintf('%s_%s', $this->appName, $this->getName());
        if (!$this->lock($lockName)) {
            $output->writeln('The command is already running in another process.');
            return Command::FAILURE;
        }

        [$target, $options] = $this->resolveTarget($input);

        // From the database clock, like the watermark of the other exports,
        // so that every file of the run shares one snapshot_at, whatever the
        // PHP process' own clock says.
        $snapshot = new \DateTimeImmutable(
            $this->entityManager->getConnection()->executeQuery('SELECT NOW()')->fetchOne()
        );

        $total = 0;

        foreach ($this->getMonths($input) as $month) {

            $rows = $this->exporter->rows($month);

            $path = $this->getPath($options['key'] ?? '', $month, $snapshot);

            $this->writeToTarget($input, $target, $options, $path, $this->toParquet($rows, $snapshot));

            // The marker row is not a slot.
            $slots = count($rows) - 1;
            $total += $slots;

            $io->writeln(sprintf('Wrote %d slots for %s to %s', $slots, $month->format('Y-m'), $path));
        }

        $io->success(sprintf('%d slots exported, snapshot %s', $total, $snapshot->format('Y-m-d H:i:s')));

        return Command::SUCCESS;
    }

    /**
     * @return \DateTimeImmutable[] first day of each month to export
     */
    private function getMonths(InputInterface $input): array
    {
        $current = new \DateTimeImmutable('first day of this month 00:00:00');

        $last = $current->modify(sprintf('+%d months', max(0, intval($input->getOption('months-after')))));

        if ($input->getOption('full')) {
            $earliest = $this->entityManager->getConnection()
                ->executeQuery('SELECT MIN(starts_at) FROM shift')
                ->fetchOne();

            $first = $earliest
                ? (new \DateTimeImmutable($earliest))->modify('first day of this month 00:00:00')
                : $current;
        } else {
            $first = $current->modify(sprintf('-%d months', max(0, intval($input->getOption('months-before')))));
        }

        $months = [];
        for ($month = $first; $month <= $last; $month = $month->modify('+1 month')) {
            $months[] = $month;
        }

        return $months;
    }

    /**
     * Partitioned by export month like the other v2 datasets, and named after
     * both the month the rows belong to and the run, so that files are never
     * rewritten: S3Queue identifies files by path only.
     */
    private function getPath(string $key, \DateTimeInterface $month, \DateTimeInterface $snapshot): string
    {
        return implode('/', array_filter([
            trim($key, '/'),
            'v2',
            self::DATASET,
            sprintf('instance=%s', $this->appName),
            sprintf('exported=%s', $snapshot->format('Y-m')),
            sprintf('%s_%s.parquet', $month->format('Y-m'), $snapshot->format('Y-m-d\TH-i-s')),
        ]));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function toParquet(array $rows, \DateTimeImmutable $snapshot): string
    {
        $schema = Schema::with(
            // Billing contract, see ShiftReportExporter
            FlatColumn::string('instance'),
            FlatColumn::string('month'),
            FlatColumn::dateTime('snapshot_at'),
            FlatColumn::string('row_kind'),
            FlatColumn::int32('user_id'),
            // Reporting
            FlatColumn::int32('shift_id'),
            FlatColumn::int32('assignment_id'),
            FlatColumn::string('activity'),
            FlatColumn::string('activity_label'),
            FlatColumn::string('activity_color'),
            FlatColumn::boolean('activity_add_to_dispatch'),
            FlatColumn::dateTime('starts_at'),
            FlatColumn::dateTime('ends_at'),
            FlatColumn::int32('break_minutes'),
            FlatColumn::int32('planned_minutes'),
            FlatColumn::string('user'),
            FlatColumn::int32('worked_minutes'),
            FlatColumn::boolean('has_adjustment'),
            FlatColumn::string('adjustment_source'),
            FlatColumn::boolean('validated'),
        );

        $rows = array_map(fn (array $row): array => [
            'instance' => $this->appName,
            'snapshot_at' => $snapshot,
            ...$row,
        ], $rows);

        $writer = new Writer(Compressions::GZIP);

        // The writer only writes to files, see ExportTasksCommand
        $tmp = sys_get_temp_dir() . '/' . uniqid('shifts_', true) . '.parquet';

        try {
            $writer->open($tmp, $schema);
            $writer->writeBatch($rows);
            $writer->close();

            return file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }
}
