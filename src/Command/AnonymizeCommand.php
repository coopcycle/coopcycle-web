<?php

namespace AppBundle\Command;

use AppBundle\Entity\Sylius\Customer;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'coopcycle:anonymize', description: 'Anonymizes a customer')]
class AnonymizeCommand extends Command
{
    public $io;
    private $entityManager;
    private $userManager;

    public function __construct(
        EntityManagerInterface $entityManager,
        UserManagerInterface $userManager)
    {
        $this->entityManager = $entityManager;
        $this->userManager = $userManager;

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'email',
                InputArgument::REQUIRED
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
        $email = $input->getArgument('email');

        $customer = $this->entityManager->getRepository(Customer::class)->findOneBy([
            'emailCanonical' => $email
        ]);

        if (null === $customer) {
            $this->io->text('Customer not found');

            return Command::FAILURE;
        }

        if (!$customer->hasUser()) {
            $this->io->text('Customer has no user associated');

            return Command::FAILURE;
        }

        $this->userManager->deleteUser($customer->getUser());

        $this->io->text('Customer anonymized successfully!');

        return Command::SUCCESS;
    }
}
