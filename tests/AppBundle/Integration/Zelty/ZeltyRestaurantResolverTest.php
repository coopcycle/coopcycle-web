<?php

namespace Tests\AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Integration\Zelty\ZeltyRestaurantResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Real-DB test: the resolver is a pair of queries, and the whole point is
 * that they select the right rows — mocking the EntityManager would assert
 * nothing but the shape of the calls.
 *
 * Each test runs in a transaction that is rolled back. LocalBusiness is
 * soft-deleteable, so remove() would only set deleted_at and leave the row
 * (and its zelty_api_key) behind to skew the next test's counts.
 */
class ZeltyRestaurantResolverTest extends KernelTestCase
{
    private ?EntityManagerInterface $em = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em !== null && $this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }

        parent::tearDown();
    }

    /**
     * Whatever else the test database happens to hold, this test's premise is
     * "every connected shop is mapped" — so make that true. Rolled back with
     * the rest of the transaction.
     */
    private function mapEveryExistingZeltyShop(): void
    {
        $this->em->createQuery(
            'UPDATE AppBundle\\Entity\\LocalBusiness r SET r.zeltyApiKey = NULL WHERE r.zeltyRestaurantId IS NULL'
        )->execute();
    }

    public function testResolvesTheShopMatchingTheZeltyRestaurantId(): void
    {
        $ours = $this->zeltyShop('Ours', zeltyRestaurantId: 877001);
        $theirs = $this->zeltyShop('Another location', zeltyRestaurantId: 877002);

        $resolver = $this->resolver();

        $this->assertSame($ours, $resolver->resolve(877001));
        $this->assertSame($theirs, $resolver->resolve(877002));
    }

    public function testAnUnknownZeltyRestaurantResolvesToNothing(): void
    {
        $this->zeltyShop('Ours', zeltyRestaurantId: 877001);

        // A sibling location of the same brand that is not on this instance:
        // the normal case, since Zelty broadcasts brand-wide.
        $this->assertNull($this->resolver()->resolve(877999));
    }

    public function testAMissingRestaurantIdResolvesToNothing(): void
    {
        $resolver = $this->resolver();

        $this->assertNull($resolver->resolve(null));
        // 0 is what the denormalizer yields when the envelope has no id.
        $this->assertNull($resolver->resolve(0));
    }

    public function testFallbackStaysOnWhileAConnectedShopIsUnmapped(): void
    {
        $this->zeltyShop('Not backfilled yet', zeltyRestaurantId: null);

        $this->assertTrue($this->resolver()->mayFallBackToUnscopedLookup());
    }

    public function testFallbackRetiresItselfOnceEveryConnectedShopIsMapped(): void
    {
        $this->mapEveryExistingZeltyShop();
        $this->zeltyShop('Backfilled', zeltyRestaurantId: 877001);

        // A shop with no Zelty key at all must not hold the fallback open.
        $plain = new LocalBusiness();
        $plain->setName('No Zelty here');
        $this->em->persist($plain);
        $this->em->flush();

        $this->assertFalse($this->resolver()->mayFallBackToUnscopedLookup());
    }

    private function resolver(): ZeltyRestaurantResolver
    {
        // A fresh instance each time: it caches the fallback answer per request.
        return new ZeltyRestaurantResolver($this->em);
    }

    private function zeltyShop(string $name, ?int $zeltyRestaurantId): LocalBusiness
    {
        $restaurant = new LocalBusiness();
        $restaurant->setName($name);
        $restaurant->setZeltyApiKey('test-key-' . uniqid());
        $restaurant->setZeltyRestaurantId($zeltyRestaurantId);

        $this->em->persist($restaurant);
        $this->em->flush();

        return $restaurant;
    }
}
