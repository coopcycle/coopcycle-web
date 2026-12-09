<?php

namespace AppBundle\Command;

use AppBundle\Entity\Sylius\ProductVariant;
use AppBundle\Entity\Sylius\TaxCategory;
use AppBundle\Entity\Sylius\TaxRate;
use AppBundle\Form\Type\ProductTaxCategoryChoiceLoader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Moves an instance's products off its legacy tax categories.
 *
 * Legacy instances carry tax categories of their own making, whose rates have
 * no country ("tva_livraison", "ust", "iva", "vat"...). The current system uses
 * a shared, country-scoped catalogue instead, and COOPCYCLE_LEGACY_TAXES exists
 * only to keep the old ones visible. Repointing the products at the equivalent
 * BASE_* category is what has to happen before that flag can go.
 *
 * Equivalence is by amount, in the instance's own country: a product taxed at
 * 10% stays taxed at 10%, which is the only property that matters for money
 * already invoiced. The semantic categories (FOOD, DRINK...) are deliberately
 * not used here, because choosing between them is a judgement each co-op has to
 * make and getting it wrong changes the rate.
 *
 * Nothing is deleted. Historical adjustments reference the legacy rates by
 * origin_code, and removing those rows would strip the tax breakdown from every
 * past order.
 */
#[AsCommand(name: 'coopcycle:taxes:migrate-legacy', description: 'Repoint products from the legacy tax categories onto the country-scoped ones')]
class MigrateLegacyTaxesCommand extends Command
{
    /**
     * Categories that are not products, and are never migrated.
     */
    private const SERVICE_CATEGORIES = ['SERVICE', 'SERVICE_TAX_EXEMPT'];

    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $country
    )
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'force', null,
                InputOption::VALUE_NONE,
                'Actually write the changes; without it the command only reports what it would do'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = $input->getOption('force');

        $io->title(sprintf('Legacy tax categories (country: %s)', $this->country));

        $legacy = $this->getLegacyCategoriesInUse();

        // Still worth checking what is stranded: an instance can have no legacy
        // category left and yet not be ready for the flag.
        if (empty($legacy)) {
            $io->text('No product uses a legacy tax category, nothing to migrate.');

            return $this->reportStranded($io);
        }

        $baseRates = $this->getBaseRatesByAmount();

        if (empty($baseRates)) {
            $io->error(sprintf(
                'No BASE_* tax rate is defined for country "%s", so there is nothing to migrate onto.',
                $this->country
            ));

            return Command::FAILURE;
        }

        $plan = [];
        $unmatched = [];

        foreach ($legacy as $row) {

            // A category carrying several different amounts has no single rate
            // to be equivalent to, so there is nothing to match it on.
            if (count($row['amounts']) !== 1) {
                $unmatched[] = $row;
                continue;
            }

            $amount = $row['amounts'][0];

            if (!isset($baseRates[$amount])) {
                $unmatched[] = $row;
                continue;
            }

            $plan[] = $row + ['target' => $baseRates[$amount]];
        }

        $io->table(
            ['legacy category', 'rate', 'amount', 'products', 'target category', 'target rate'],
            array_map(fn (array $row): array => [
                $row['category_code'],
                $row['rate_codes'],
                self::formatAmounts($row['amounts']),
                $row['variants'],
                $row['target']->getCategory()->getCode(),
                $row['target']->getCode(),
            ], $plan)
        );

        // A legacy rate whose amount does not exist in the country's catalogue
        // cannot be migrated mechanically: someone has to decide what it should
        // become, and that decision changes what customers are charged.
        if (!empty($unmatched)) {
            $io->error('No equivalent rate for these, migrate them by hand:');
            $io->table(
                ['legacy category', 'rate', 'amount', 'products'],
                array_map(fn (array $row): array => [
                    $row['category_code'],
                    $row['rate_codes'],
                    self::formatAmounts($row['amounts']),
                    $row['variants'],
                ], $unmatched)
            );

            return Command::FAILURE;
        }

        if (!$force) {
            $io->note(sprintf(
                '%d products would be repointed. Re-run with --force to apply.',
                array_sum(array_column($plan, 'variants'))
            ));

            // What would still be stranded afterwards. Worth knowing before the
            // write rather than after it, since it decides whether migrating is
            // enough to take this instance off the flag.
            $remaining = array_filter(
                $this->getStrandedCategories(),
                fn (array $row): bool => !in_array(
                    $row['category_code'],
                    array_column($plan, 'category_code'),
                    true
                )
            );

            if (!empty($remaining)) {
                $io->warning(
                    'These would still be on a category the form will not offer, '
                        . 'and this command cannot move them:'
                );
                $io->table(
                    ['category', 'products'],
                    array_map(fn (array $row): array => [
                        $row['category_code'],
                        $row['variants'],
                    ], $remaining)
                );
            }

            return Command::SUCCESS;
        }

        $migrated = 0;
        foreach ($plan as $row) {
            $targetCode = $row['target']->getCategory()->getCode();
            $migrated += $this->migrate($row['category_code'], $targetCode);
            $io->writeln(sprintf('  %s -> %s', $row['category_code'], $targetCode));
        }

        $io->success(sprintf(
            '%d products repointed. The legacy categories and rates are left in place, '
                . 'past orders still reference them.',
            $migrated
        ));

        return $this->reportStranded($io);
    }

    /**
     * Says plainly whether the instance is now safe to take off the flag.
     * Without it the only signal is the absence of an error, which does not
     * cover a category the legacy query never looked at — nor an instance that
     * had nothing to migrate in the first place.
     */
    private function reportStranded(SymfonyStyle $io): int
    {
        $stranded = $this->getStrandedCategories();

        if (!empty($stranded)) {
            $io->error(
                'Products remain on categories the form will not offer once '
                    . 'COOPCYCLE_LEGACY_TAXES is 0. Do not flip the flag yet:'
            );
            $io->table(
                ['category', 'products'],
                array_map(fn (array $row): array => [
                    $row['category_code'],
                    $row['variants'],
                ], $stranded)
            );

            return Command::FAILURE;
        }

        $io->success('Every product is on a category the form offers; the flag can be set to 0.');

        return Command::SUCCESS;
    }

    /**
     * Categories with a country-less rate and at least one product on them.
     *
     * Grouped by category, not by rate: a category holding more than one
     * country-less rate would otherwise appear once per rate, be migrated once
     * per rate, and have its products counted once per rate in the dry run.
     * Such a category is reported with every amount it carries, so that
     * execute() can refuse it rather than pick one of them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getLegacyCategoriesInUse(): array
    {
        $sql = <<<SQL
            SELECT c.code AS category_code,
                   string_agg(DISTINCT r.code, ', ') AS rate_codes,
                   array_agg(DISTINCT r.amount) AS amounts,
                   count(DISTINCT v.id) AS variants
            FROM sylius_tax_category c
            JOIN sylius_tax_rate r ON r.category_id = c.id
            JOIN sylius_product_variant v ON v.tax_category_id = c.id
            WHERE (r.country IS NULL OR r.country = '')
              AND c.code NOT IN (:service_categories)
            GROUP BY c.code
            ORDER BY count(DISTINCT v.id) DESC
            SQL;

        $rows = $this->entityManager->getConnection()->executeQuery(
            $sql,
            ['service_categories' => self::SERVICE_CATEGORIES],
            ['service_categories' => \Doctrine\DBAL\ArrayParameterType::STRING]
        )->fetchAllAssociative();

        return array_map(function (array $row): array {
            // array_agg comes back as the Postgres literal "{0.10000,0.20000}".
            $row['amounts'] = array_map(
                self::normalizeAmount(...),
                explode(',', trim((string) $row['amounts'], '{}'))
            );

            return $row;
        }, $rows);
    }

    /**
     * The country's base rates, keyed by amount, which is what makes a legacy
     * category and a new one equivalent.
     *
     * @return array<string, TaxRate>
     */
    private function getBaseRatesByAmount(): array
    {
        $rates = $this->entityManager->getRepository(TaxRate::class)
            ->createQueryBuilder('r')
            ->join(TaxCategory::class, 'c', \Doctrine\ORM\Query\Expr\Join::WITH, 'r.category = c.id')
            ->andWhere('c.code LIKE :base')
            ->andWhere('LOWER(r.country) = LOWER(:country)')
            ->setParameter('base', 'BASE%')
            ->setParameter('country', $this->country)
            ->getQuery()
            ->getResult();

        $byAmount = [];
        foreach ($rates as $rate) {
            $byAmount[self::normalizeAmount($rate->getAmount())] = $rate;
        }

        return $byAmount;
    }

    /**
     * The database returns a decimal as "0.20000" and Doctrine hydrates it as
     * 0.2, so both sides have to be brought to the same shape before they can
     * be compared as keys.
     */
    private static function normalizeAmount(mixed $amount): string
    {
        return number_format((float) $amount, 5, '.', '');
    }

    private static function formatAmounts(array $amounts): string
    {
        return implode(', ', array_map(
            fn (string $amount): string => sprintf('%s%%', (float) $amount * 100),
            $amounts
        ));
    }

    /**
     * Repointed through the ORM rather than with an UPDATE, so that the entity
     * listeners a product change normally triggers still run.
     *
     * Done in batches, each one flushed and then cleared: the largest instance
     * on the list has 23k products, and holding every one of them in the unit
     * of work for the length of the run is what would make this fall over.
     * The ids are collected up front rather than iterated, because clearing
     * while walking a result set is not safe.
     */
    private function migrate(string $legacyCategoryCode, string $targetCategoryCode): int
    {
        $ids = $this->entityManager->getRepository(ProductVariant::class)
            ->createQueryBuilder('v')
            ->select('v.id')
            ->join(TaxCategory::class, 'c', \Doctrine\ORM\Query\Expr\Join::WITH, 'v.taxCategory = c.id')
            ->andWhere('c.code = :code')
            ->setParameter('code', $legacyCategoryCode)
            ->getQuery()
            ->getSingleColumnResult();

        $count = 0;

        foreach (array_chunk($ids, self::BATCH_SIZE) as $chunk) {

            // Re-read on every batch: the clear() below detaches it, and a
            // detached category cannot be assigned to the next batch.
            $target = $this->entityManager->getRepository(TaxCategory::class)
                ->findOneBy(['code' => $targetCategoryCode]);

            $variants = $this->entityManager->getRepository(ProductVariant::class)
                ->createQueryBuilder('v')
                ->andWhere('v.id IN (:ids)')
                ->setParameter('ids', $chunk)
                ->getQuery()
                ->getResult();

            foreach ($variants as $variant) {
                $variant->setTaxCategory($target);
                $count++;
            }

            $this->entityManager->flush();
            $this->entityManager->clear();
        }

        return $count;
    }

    /**
     * Products left on a category the form will not offer once the flag is
     * dropped. These are not legacy in the sense this command migrates — their
     * rate has a country — but they are just as stranded: the category vanishes
     * from the dropdown, and PriceWithTaxType requires one, so the shop cannot
     * save the product at all.
     *
     * The service categories are excluded, as everywhere else here: every
     * on-demand delivery ever ordered leaves a variant on SERVICE or
     * SERVICE_TAX_EXEMPT (ProductVariantFactory::createForOnDemandDelivery),
     * and those are not shop products and never reach the form.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getStrandedCategories(): array
    {
        $sql = <<<SQL
            SELECT c.code AS category_code, count(DISTINCT v.id) AS variants
            FROM sylius_tax_category c
            JOIN sylius_product_variant v ON v.tax_category_id = c.id
            WHERE c.code NOT IN (:product_categories)
              AND c.code NOT IN (:service_categories)
            GROUP BY c.code
            ORDER BY count(DISTINCT v.id) DESC
            SQL;

        return $this->entityManager->getConnection()->executeQuery(
            $sql,
            [
                'product_categories' => ProductTaxCategoryChoiceLoader::PRODUCT_TAX_CATEGORIES,
                'service_categories' => self::SERVICE_CATEGORIES,
            ],
            [
                'product_categories' => \Doctrine\DBAL\ArrayParameterType::STRING,
                'service_categories' => \Doctrine\DBAL\ArrayParameterType::STRING,
            ]
        )->fetchAllAssociative();
    }
}
