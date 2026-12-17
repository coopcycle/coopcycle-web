<?php

namespace AppBundle\Command;

use Carbon\Carbon;
use Psr\Log\LoggerInterface;
use Redis;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'coopcycle:datetime:mock', description: 'Mock the current date')]
class MockDatetimeCommand extends Command
{
    public function __construct(
        private readonly Redis $redis,
        private readonly string $environment,
        private readonly LoggerInterface $logger,
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'datetime',
                'd',
                InputOption::VALUE_REQUIRED,
                'The date to mock.'
            )
            ->addOption(
                'reset',
                'r',
                InputOption::VALUE_NONE,
                'Reset the mock.'
            );
    }

    /**
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ('test' !== $this->environment) {
            $this->logger->error('This command can only be executed in test environment');
            return Command::FAILURE;
        }

        $reset = $input->getOption('reset');

        if (false !== $reset) {
            // in this case, the option was passed when running the command

            $this->logger->info('Resetting date mock');

            $this->redis->del('datetime:now');

            return Command::SUCCESS;
        }

        $datetime = $input->getOption('datetime');

        if (null === $datetime) {
            $this->logger->error('No date provided');
            return Command::FAILURE;
        }

        $this->logger->info('Mocking date: ' . $datetime);

        $this->redis->set('datetime:now', Carbon::parse($datetime)->toAtomString());

        return Command::SUCCESS;
    }
}
