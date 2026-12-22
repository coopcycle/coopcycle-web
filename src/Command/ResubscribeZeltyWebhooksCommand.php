<?php

namespace AppBundle\Command;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Integration\Zelty\ZeltyConnectService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Re-register the webhook list for every Zelty-connected shop.
 *
 * Subscriptions are written once, when a restaurant saves its API key, so
 * adding an event to ZeltyConnectService does nothing for shops that are
 * already connected — they keep whatever list existed on the day they
 * connected. Deploying a new event without running this leaves it dead:
 * the endpoint is live and Zelty never calls it.
 *
 * Safe to re-run: upsertWebhooks replaces the list with the current one.
 */
#[AsCommand(
    name: 'coopcycle:zelty:resubscribe-webhooks',
    description: 'Re-register Zelty webhooks for every connected shop, so newly added events are delivered.'
)]
class ResubscribeZeltyWebhooksCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ZeltyConnectService $connectService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'List the shops that would be re-subscribed, call nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io     = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        /** @var LocalBusiness[] $restaurants */
        $restaurants = $this->em->getRepository(LocalBusiness::class)
            ->createQueryBuilder('r')
            ->where('r.zeltyApiKey IS NOT NULL')
            ->andWhere("r.zeltyApiKey != ''")
            ->andWhere('r.deletedAt IS NULL')
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();

        if (count($restaurants) === 0) {
            $io->success('No shop is connected to Zelty.');

            return Command::SUCCESS;
        }

        $done = 0;
        $failed = 0;

        foreach ($restaurants as $restaurant) {
            $label = sprintf('#%d %s', $restaurant->getId(), $restaurant->getName());

            if ($dryRun) {
                $io->writeln(sprintf('  would re-subscribe %s', $label));
                $done++;
                continue;
            }

            // One revoked key must not stop the rest: a shop that has
            // cancelled its Zelty contract still has a stored key.
            try {
                $this->connectService->resubscribe($restaurant);
                $io->writeln(sprintf('  <info>ok</info>       %s', $label));
                $done++;
            } catch (\Throwable $e) {
                $io->writeln(sprintf('  <error>failed</error>   %s — %s', $label, $e->getMessage()));
                $failed++;
            }
        }

        $io->newLine();
        $io->writeln(sprintf('re-subscribed: %d   failed: %d', $done, $failed));

        if ($failed > 0) {
            $io->warning('Some shops were not re-subscribed; they will not receive the new events.');

            return Command::FAILURE;
        }

        $io->success($dryRun ? 'Dry run: nothing was changed.' : 'Every connected shop is on the current webhook list.');

        return Command::SUCCESS;
    }
}
