<?php

namespace AppBundle\Command;

use AppBundle\Domain\Order\Event\OrderCreated;
use AppBundle\MessageHandler\Order\PublishLiveUpdate;
use AppBundle\MessageHandler\Order\SendRemotePushNotification;
use AppBundle\Sylius\OrderProcessing\OrderTaxesProcessor;
use AppBundle\Sylius\Order\AdjustmentInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'coopcycle:notifications:order', description: 'Send a notification about a created order')]
class OrderNotificationCommand extends Command
{
    public $orderRepository;
    public $websocket;
    public $push;
    /**
     * @var \Symfony\Component\Console\Style\SymfonyStyle
     */
    public $io;
    public function __construct(
        RepositoryInterface $orderRepository,
        PublishLiveUpdate $websocket,
        SendRemotePushNotification $push)
    {
        $this->orderRepository = $orderRepository;

        $this->websocket = $websocket;
        $this->push = $push;

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'order',
                'o',
                InputOption::VALUE_REQUIRED,
                'Order id'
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
        $order = $this->orderRepository->find($input->getOption('order'));

        if (null === $order) {
            return Command::FAILURE;
        }

        $event = new OrderCreated($order);

        call_user_func_array($this->websocket, [ $event ]);
        call_user_func_array($this->push, [ $event ]);

        return Command::SUCCESS;
    }
}
