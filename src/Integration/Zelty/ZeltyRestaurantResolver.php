<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Works out which shop an inbound Zelty webhook is about.
 *
 * Zelty broadcasts its webhooks brand-wide: every dish, menu and option event
 * fired anywhere in a brand reaches every integration of that brand, and the
 * dish/menu/option endpoints carry no restaurant in their URL (unlike
 * catalog.push, which is per shop). The envelope's "restaurant_id" is the only
 * thing that says who the event is for, so it is what the shop is matched on.
 *
 * Until this existed the id was ignored entirely and the product was looked up
 * by Zelty id across the whole instance: a dish marked out of stock at one
 * location of a chain disabled it on another location's CoopCycle menu.
 */
class ZeltyRestaurantResolver
{
    /**
     * Cache for the legacy check below — one webhook request resolves several
     * times (a payload can carry many dishes).
     */
    private ?bool $hasUnmappedShops = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * The shop the event belongs to, or null when it is not ours to act on.
     *
     * Returning null is the normal case, not an error: most of what Zelty
     * broadcasts is about other locations of the same brand.
     */
    public function resolve(?int $zeltyRestaurantId): ?LocalBusiness
    {
        if ($zeltyRestaurantId === null || $zeltyRestaurantId === 0) {
            return null;
        }

        // deletedAt is checked explicitly rather than trusting Gedmo's
        // soft-delete filter: a closed shop must never claim a brand's
        // webhooks back, and a webhook is not guaranteed to run with the
        // filter on (the console does not).
        return $this->em->getRepository(LocalBusiness::class)
            ->createQueryBuilder('r')
            ->where('r.zeltyRestaurantId = :zeltyRestaurantId')
            ->andWhere('r.deletedAt IS NULL')
            ->setParameter('zeltyRestaurantId', $zeltyRestaurantId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Whether an unmatched event may still be applied the old, unscoped way.
     *
     * A shop connected before zeltyRestaurantId existed has none until it is
     * backfilled, and every one of its events would look like another brand's.
     * Ignoring them outright would silently stop catalog updates for every
     * such shop between deploying this and running
     * coopcycle:zelty:backfill-restaurant-ids.
     *
     * So while any connected shop is still unmapped, an unmatched event falls
     * back to the previous instance-wide behaviour. Once the backfill is done
     * this returns false for good and the fallback is gone — it retires
     * itself, no follow-up deploy needed.
     */
    public function mayFallBackToUnscopedLookup(): bool
    {
        if ($this->hasUnmappedShops === null) {
            $count = (int) $this->em->getRepository(LocalBusiness::class)
                ->createQueryBuilder('r')
                ->select('COUNT(r.id)')
                ->where('r.zeltyApiKey IS NOT NULL')
                ->andWhere("r.zeltyApiKey != ''")
                ->andWhere('r.zeltyRestaurantId IS NULL')
                ->andWhere('r.deletedAt IS NULL')
                ->getQuery()
                ->getSingleScalarResult();

            $this->hasUnmappedShops = $count > 0;

            if ($this->hasUnmappedShops) {
                $this->logger?->warning(
                    'Zelty webhook applied without restaurant scoping: {count} connected shop(s) have no zelty_restaurant_id. Run coopcycle:zelty:backfill-restaurant-ids.',
                    ['count' => $count]
                );
            }
        }

        return $this->hasUnmappedShops;
    }
}
