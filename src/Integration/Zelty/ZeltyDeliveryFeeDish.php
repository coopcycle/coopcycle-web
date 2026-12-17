<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Sylius\Taxation\TaxesHelper;
use Psr\Log\LoggerInterface;

/**
 * Owns the "Frais de livraison" dish a restaurant's delivery fee is pushed as.
 *
 * The fee is sent to Zelty as an ordinary dish line, so the order push needs a
 * dish id Zelty recognises. That id is stored on the restaurant as a bare
 * integer and is never scoped to a catalog, so it can go stale without anything
 * noticing: a dish deleted in Zelty, or an id typed in by hand, makes Zelty
 * refuse every order from that shop.
 *
 * Both methods expect the caller to have pointed ZeltyClient at the restaurant
 * already, via setRestaurant().
 */
class ZeltyDeliveryFeeDish
{
    public const NAME = 'Frais de livraison';

    public function __construct(
        private readonly ZeltyClient $zeltyClient,
        private readonly TaxesHelper $taxesHelper,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Creates the dish in Zelty and stores its id on the restaurant.
     *
     * Does not flush: the caller owns the transaction, and the push path needs
     * the id committed before it retries.
     *
     * @throws \RuntimeException when Zelty accepts the call but returns no id
     * @throws \Symfony\Contracts\HttpClient\Exception\ExceptionInterface when the call itself fails
     */
    public function create(LocalBusiness $restaurant): int
    {
        // Zelty expects VAT rates as an integer, where 1000 = 10%.
        $serviceTaxRate = $this->taxesHelper->getServiceTaxRate();
        $tax = $serviceTaxRate !== null ? (int) round($serviceTaxRate->getAmount() * 10000) : 0;

        $dish = $this->zeltyClient->createDish([
            'name'         => self::NAME,
            'price'        => 0,
            'tax'          => $tax,
            'tax_takeaway' => $tax,
            'tax_delivery' => $tax,
        ]);

        if (empty($dish['id'])) {
            throw new \RuntimeException('Zelty did not return a dish ID');
        }

        $previous = $restaurant->getZeltyDeliveryFeeDishId();
        $restaurant->setZeltyDeliveryFeeDishId((int) $dish['id']);

        $this->logger->info('Zelty delivery fee dish created', [
            'restaurant_id' => $restaurant->getId(),
            'previous_id'   => $previous,
            'dish_id'       => (int) $dish['id'],
        ]);

        return (int) $dish['id'];
    }

    /**
     * Whether the restaurant's configured fee dish is one Zelty still holds.
     *
     * Zelty has no single-dish lookup, so this reads the whole dish list. Keep
     * it off the successful push path.
     *
     * @throws \Symfony\Contracts\HttpClient\Exception\ExceptionInterface when Zelty cannot be reached
     */
    public function exists(LocalBusiness $restaurant): bool
    {
        $dishId = $restaurant->getZeltyDeliveryFeeDishId();

        if ($dishId === null) {
            return false;
        }

        foreach ($this->zeltyClient->getDishes() as $dish) {
            if (isset($dish['id']) && (int) $dish['id'] === $dishId) {
                return true;
            }
        }

        return false;
    }
}
