<?php

namespace AppBundle\Command;

use AppBundle\Entity\Task;
use AppBundle\Entity\Task\Group as TaskGroup;
use AppBundle\Message\ImportTasks;
use AppBundle\Service\RemotePushNotificationManager;
use AppBundle\Service\LiveUpdates;
use AppBundle\Doctrine\EventSubscriber\TaskSubscriber\TaskListProvider;
use AppBundle\Spreadsheet\TaskSpreadsheetParser;
use Doctrine\ORM\EntityManagerInterface;
use Hashids\Hashids;
use League\Flysystem\Filesystem;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'coopcycle:tasks:import', description: 'Import tasks')]
class ImportTasksCommand extends Command
{
    public $io;
    private $objectManager;
    private $taskImportsFilesystem;
    private $spreadsheetParser;
    private $validator;
    private $liveUpdates;
    private $hashids;

    public function __construct(
        EntityManagerInterface $objectManager,
        Filesystem $taskImportsFilesystem,
        TaskSpreadsheetParser $spreadsheetParser,
        ValidatorInterface $validator,
        LiveUpdates $liveUpdates,
        string $secret,
        private TaskListProvider $taskListProvider)
    {
        $this->objectManager = $objectManager;
        $this->taskImportsFilesystem = $taskImportsFilesystem;
        $this->spreadsheetParser = $spreadsheetParser;
        $this->validator = $validator;
        $this->liveUpdates = $liveUpdates;
        $this->hashids = new Hashids($secret, 8);

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'filename',
                InputArgument::REQUIRED
            )
            ->addArgument(
                'token',
                InputArgument::REQUIRED
            )
            ->addOption(
                'date',
                'd',
                InputOption::VALUE_REQUIRED,
                'The default date',
                'now'
            )
            ;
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
        $filename = $input->getArgument('filename');
        $token = $input->getArgument('token');

        $date = new \DateTime($input->getOption('date'));

        RemotePushNotificationManager::disable();

        $decoded = $this->hashids->decode($token);
        if (count($decoded) !== 1) {
            $this->io->caution(sprintf('Token "%s" could not be decoded', $token));
            return Command::FAILURE;
        }

        $taskGroupId = current($decoded);

        $taskGroup = $this->objectManager
            ->getRepository(TaskGroup::class)
            ->find($taskGroupId);

        if (!$taskGroup) {
            $this->io->caution(sprintf('TaskGroup #%d does not exist', $taskGroupId));
            return Command::FAILURE;
        }

        // Download file locally
        $tempDir = sys_get_temp_dir();
        $tempnam = tempnam($tempDir, 'coopcycle_task_import');

        if (false === file_put_contents($tempnam, $this->taskImportsFilesystem->read($filename))) {
            $this->io->caution('Could not write temp file');
            return Command::FAILURE;
        }

        try {

            $result = $this->spreadsheetParser->parse($tempnam, [
                'date' => $date
            ]);

            // As it always has, this fails the whole file on the first thing wrong with it
            if ($result->hasErrors()) {
                $errors = $result->getSortedErrors();
                $firstRow = reset($errors);

                throw new \Exception($firstRow[0] ?? 'Could not read the file');
            }

            $rows = $result->getData();

            $this->io->text(sprintf('Importing %d tasks…', count($rows)));

            foreach ($rows as $row) {
                $violations = $this->validator->validate($row['task']);
                if (count($violations) > 0) {
                    throw new \Exception($violations->get(0)->getMessage());
                }
            }

        } catch (\Exception $e) {

            $this->io->error($e->getMessage());

            $this->liveUpdates->toDispatchers('task_import:failure', [
                'token' => $token,
                'message' => $e->getMessage()
            ]);
            unlink($tempnam);
            return Command::FAILURE;
        }

        foreach ($rows as $row) {
            $task = $row['task'];

            // Every task of the file goes into the group the token names, whatever the
            // group column says
            $task->setGroup($taskGroup);

            if (!is_null($row['assign'])) {
                [ $user, $assignAt ] = $row['assign'];
                $this->taskListProvider
                    ->getTaskListForUserAndDate($assignAt, $user)
                    ->appendTask($task);
            }

            $this->objectManager->persist($task);
        }

        $this->objectManager->flush();

        $this->io->success(sprintf('Finished importing file %s', $filename));

        $this->liveUpdates->toDispatchers('task_import:success', ['token' => $token]);

        unlink($tempnam);

        return Command::SUCCESS;
    }
}
