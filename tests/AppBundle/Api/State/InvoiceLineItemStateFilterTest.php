<?php

namespace Tests\AppBundle\Api\State;

use ApiPlatform\Doctrine\Orm\Extension\FilterEagerLoadingExtension;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Metadata\GetCollection;
use AppBundle\Api\State\InvoiceLineItemStateFilter;
use AppBundle\Entity\Sylius\Order;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The invoicing providers hand their query to API Platform's collection
 * extensions, among them FilterEagerLoadingExtension, which wraps it in a
 * "WHERE o.id IN (SELECT ...)" subquery and re-aliases the WHERE clause.
 *
 * Its replacement patterns only match "<alias>." occurrences, so a raw DQL
 * fragment correlating on a bare "o" silently keeps the *outer* alias and turns
 * the subquery into a correlated one that Postgres re-runs per row - which took
 * /admin/invoicing from ~2s to ~30s on larger tenants.
 */
class InvoiceLineItemStateFilterTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private InvoiceLineItemStateFilter $stateFilter;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->stateFilter = new InvoiceLineItemStateFilter();
    }

    public function testApplyKeepsCancelledDeliveryCheckCorrelatedToTheInnerAlias(): void
    {
        $sql = $this->buildEagerLoadedSql(fn ($qb) => $this->stateFilter->apply($qb, 'o'));

        $this->assertSubqueryIsNotCorrelatedToOuterAlias($sql);
    }

    public function testApplyPendingKeepsCancelledDeliveryCheckCorrelatedToTheInnerAlias(): void
    {
        $sql = $this->buildEagerLoadedSql(fn ($qb) => $this->stateFilter->applyPending($qb, 'o'));

        $this->assertSubqueryIsNotCorrelatedToOuterAlias($sql);
    }

    private function buildEagerLoadedSql(callable $applyFilter): string
    {
        $qb = $this->entityManager->getRepository(Order::class)
            ->createOptimizedQueryBuilder('o')
            ->addSelect('v', 'vr')
            ->leftJoin('o.vendors', 'v')
            ->leftJoin('v.restaurant', 'vr');

        $applyFilter($qb);

        (new FilterEagerLoadingExtension(true))->applyToCollection(
            $qb,
            new QueryNameGenerator(),
            Order::class,
            new GetCollection(uriTemplate: '/invoice_line_items'),
            []
        );

        return $qb->getQuery()->getSQL();
    }

    private function assertSubqueryIsNotCorrelatedToOuterAlias(string $sql): void
    {
        $subquery = substr($sql, strpos($sql, 'IN (SELECT'));
        $outerAlias = substr($sql, strpos($sql, 'WHERE ') + 6, strpos($sql, '.id IN (SELECT') - strpos($sql, 'WHERE ') - 6);

        $this->assertStringContainsString('EXISTS (SELECT', $subquery, 'the cancelled-delivery check should be part of the subquery');
        $this->assertStringNotContainsString(
            sprintf('= %s.id', $outerAlias),
            $subquery,
            sprintf('the subquery must not correlate on the outer alias "%s"', $outerAlias)
        );
    }
}
