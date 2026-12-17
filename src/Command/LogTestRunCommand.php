<?php

namespace AppBundle\Command;

use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'coopcycle:tests:log', description: 'Log a test run')]
class LogTestRunCommand extends Command
{
    public function __construct(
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
                'message',
                'm',
                InputOption::VALUE_REQUIRED,
                'The date to mock.'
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

        $message = $input->getOption('message');

        if (null === $message) {
            $this->logger->error('No message provided');
            return Command::FAILURE;
        }

        $this->logger->info('TestRun: ' . $message);

        return Command::SUCCESS;
    }
}
