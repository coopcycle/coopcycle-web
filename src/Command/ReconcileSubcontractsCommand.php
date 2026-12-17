<?php

declare(strict_types=1);

namespace AppBundle\Command;

use AppBundle\Service\Subcontracting\SubcontractReconciler;
use Carbon\Carbon;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Asks subcontractors about the deliveries we sent them and heard nothing of
 * for a while, in case an event got lost. Run by the scheduler.
 *
 * A subcontractor that can't be reached is skipped: the next run asks again.
 *
 * @see docs/subcontracting.md
 */
final class ReconcileSubcontractsCommand extends Command
{
    protected static $defaultName = 'coopcycle:subcontracting:reconcile';

    public function __construct(
        private readonly SubcontractReconciler $reconciler,
        private readonly bool $subcontractingEnabled = false,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Catches up on the events subcontractors sent us but we never got')
            ->addOption('idle', null, InputOption::VALUE_REQUIRED, 'Minutes without news before we ask', '30');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->subcontractingEnabled) {
            $output->writeln('Subcontracting is not enabled on this instance, nothing to do.');

            return Command::SUCCESS;
        }

        $now = Carbon::now();
        $subcontracts = $this->reconciler->findIdle($now, (int) $input->getOption('idle'));

        $missed = 0;
        foreach ($subcontracts as $subcontract) {
            try {
                $missed += $this->reconciler->reconcile($subcontract, $now);
            } catch (ExceptionInterface) {
                // Logged by the client
                $output->writeln(sprintf('Could not reach %s for subcontract %s', $subcontract->getSubcontractor()->getName(), $subcontract->getId()));
            }
        }

        $output->writeln(sprintf('%d subcontract(s) checked, %d missed event(s) applied.', count($subcontracts), $missed));

        return Command::SUCCESS;
    }
}
