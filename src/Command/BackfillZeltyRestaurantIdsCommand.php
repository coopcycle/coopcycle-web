<?php

namespace AppBundle\Command;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Integration\Zelty\ZeltyClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fill in LocalBusiness.zeltyRestaurantId for shops connected to Zelty before
 * that field existed.
 *
 * Until a shop has one, its inbound webhooks cannot be told apart from those
 * of other locations of the same brand, and ZeltyRestaurantResolver keeps
 * falling back to the old instance-wide lookup for everyone. Once every
 * connected shop is mapped, that fallback switches itself off.
 */
#[AsCommand(
    name: 'coopcycle:zelty:backfill-restaurant-ids',
    description: 'Record which Zelty restaurant each Zelty-connected shop is.'
)]
class BackfillZeltyRestaurantIdsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ZeltyClient $zeltyClient,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would be set, write nothing.')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Also re-resolve shops that already have an id.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $qb = $this->em->getRepository(LocalBusiness::class)
            ->createQueryBuilder('r')
            ->where('r.zeltyApiKey IS NOT NULL')
            ->andWhere("r.zeltyApiKey != ''")
            ->orderBy('r.id', 'ASC');

        if (!$input->getOption('force')) {
            $qb->andWhere('r.zeltyRestaurantId IS NULL');
        }

        /** @var LocalBusiness[] $restaurants */
        $restaurants = $qb->getQuery()->getResult();

        if ([] === $restaurants) {
            $io->success('Every Zelty-connected shop already has a Zelty restaurant id.');

            return Command::SUCCESS;
        }

        $io->note(sprintf('%d shop(s) to resolve.', count($restaurants)));

        $resolved = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($restaurants as $restaurant) {
            $label = sprintf('#%d %s', $restaurant->getId(), $restaurant->getName());

            try {
                $this->zeltyClient->setRestaurant($restaurant);
                $zeltyRestaurants = $this->zeltyClient->getRestaurants();
            } catch (\Throwable $e) {
                // A revoked or mistyped key must not stop the rest of the run.
                $io->writeln(sprintf('  <error>✗</error> %s — %s', $label, $e->getMessage()));
                $failed++;
                continue;
            }

            if (count($zeltyRestaurants) !== 1 || !isset($zeltyRestaurants[0]['id'])) {
                // A brand-wide key cannot say which shop it stands for; leave
                // it unset rather than pick one at random.
                $io->writeln(sprintf(
                    '  <comment>~</comment> %s — key sees %d restaurants, cannot decide',
                    $label,
                    count($zeltyRestaurants)
                ));
                $skipped++;
                continue;
            }

            $zeltyRestaurantId = (int) $zeltyRestaurants[0]['id'];

            $io->writeln(sprintf(
                '  <info>✓</info> %s — Zelty restaurant %d (%s)',
                $label,
                $zeltyRestaurantId,
                $zeltyRestaurants[0]['name'] ?? '?'
            ));

            if (!$dryRun) {
                $restaurant->setZeltyRestaurantId($zeltyRestaurantId);
            }

            $resolved++;
        }

        if (!$dryRun) {
            $this->em->flush();
        }

        $io->newLine();
        $io->writeln(sprintf('resolved: %d   undecidable: %d   failed: %d', $resolved, $skipped, $failed));

        if ($dryRun) {
            $io->note('Dry run: nothing was written.');

            return Command::SUCCESS;
        }

        if ($skipped > 0 || $failed > 0) {
            $io->warning('Some shops are still unmapped, so webhooks stay unscoped instance-wide until they are resolved.');

            return Command::FAILURE;
        }

        $io->success('All Zelty-connected shops are mapped; webhook scoping is now active.');

        return Command::SUCCESS;
    }
}
