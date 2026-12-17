<?php

namespace AppBundle\Command;

use AppBundle\Fixtures\DatabasePurger;
use Doctrine\ORM\EntityManagerInterface;
use Fidry\AliceDataFixtures\LoaderInterface;
use Fidry\AliceDataFixtures\Persistence\PurgeMode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\StyleInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'coopcycle:fixtures:load', description: 'Load fixtures')]
class LoadFixturesCommand extends Command
{
    private ?StyleInterface $io;

    public function __construct(
        private readonly DatabasePurger $databasePurger,
        private readonly LoaderInterface $fixturesLoader,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $projectDir,
        private readonly string $environment
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'setup',
                's',
                InputOption::VALUE_REQUIRED,
                'The platform setup files to load fixtures from.'
            )
            ->addOption(
                'file',
                'f',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'The files to load fixtures from.'
            );
    }

    protected function initialize(InputInterface $input, OutputInterface $output)
    {
        $this->io = new SymfonyStyle($input, $output);
    }

    /**
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '512M');

        if ('test' !== $this->environment) {
            $this->io->error('This command can only be executed in test environment');
            return Command::FAILURE;
        }

        $output->writeln('Purging database…');
        $this->databasePurger->purge();
        $this->databasePurger->resetSequences();

        $setupFile = $input->getOption('setup');

        $hasSetupFile = null !== $setupFile;
        if ($hasSetupFile) {
            $output->writeln('Loading fixtures from setup file: ' . $setupFile);

            $filePaths = [
                $this->projectDir . '/' . $setupFile
            ];

            $this->fixturesLoader->load($filePaths, $_SERVER, [], PurgeMode::createNoPurgeMode());
        }

        $files = $input->getOption('file');

        if (empty($files)) {
            $this->io->error('No files specified');
            return Command::FAILURE;
        }

        $output->writeln('Loading fixtures from files: ' . implode(', ', $files));

        $filePaths = array_map(fn($file) => $this->projectDir . '/' . $file, $files);

        $this->fixturesLoader->load($filePaths, $_SERVER, [], PurgeMode::createNoPurgeMode());

        // Flush changes made by custom processors
        $this->entityManager->flush();

        return Command::SUCCESS;
    }
}
