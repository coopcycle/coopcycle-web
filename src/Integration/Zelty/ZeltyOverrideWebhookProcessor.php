<?php

namespace AppBundle\Integration\Zelty;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductRepository;
use AppBundle\Integration\Zelty\Dto\ZeltyOverrideWebhookPayload;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies a restaurant-level override to the shop it belongs to.
 *
 * Only the disable flag is acted on. The payload also carries price,
 * price_togo and price_delivery, but the catalog import reads none of them —
 * it prices every item from the brand-level price and ignores the per
 * restaurant overrides the catalog ships alongside it. Honouring an override
 * price here and nowhere else would mean the next catalog pull silently reset
 * it, so prices are deliberately left alone until the importer reads
 * overrides too.
 *
 * Scoping is strict, with no unscoped fallback: these events were never
 * handled before, so there is no previous behaviour to preserve, and
 * an override is meaningless without knowing whose it is.
 */
class ZeltyOverrideWebhookProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $em,
        private readonly ZeltyActivityRecorder $activityRecorder,
        private readonly ZeltyRestaurantResolver $restaurantResolver,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        if (!$data instanceof ZeltyOverrideWebhookPayload) {
            return new JsonResponse(['status' => 'success']);
        }

        // Null means the override exists but sets no disable value, so there
        // is nothing to say about availability.
        if ($data->itemId === null || $data->disable === null) {
            return new JsonResponse(['status' => 'ignored']);
        }

        $restaurant = $this->restaurantResolver->resolve($data->resolveRestaurantId());

        if ($restaurant === null) {
            return new JsonResponse(['status' => 'ignored']);
        }

        $product = $this->productRepository->findByZeltyItemId((string) $data->itemId, $restaurant);

        if ($product === null) {
            return new JsonResponse(['status' => 'ignored']);
        }

        $product->setZeltyBlocked(Product::ZELTY_STATE_OVERRIDE_DISABLED, $data->disable);
        $product->setEnabled($product->isZeltyAvailable());

        $this->activityRecorder->setRestaurantId($restaurant->getId());
        $this->activityRecorder->record(
            $product->isEnabled()
                ? ZeltyActivityRecorder::PRODUCT_ENABLED
                : ZeltyActivityRecorder::PRODUCT_DISABLED,
            [
                'id'       => $product->getId(),
                'name'     => $product->getName(),
                'reason'   => 'restaurant_override',
                'zelty_id' => (string) $data->itemId,
            ]
        );

        $this->em->flush();

        return new JsonResponse(['status' => 'success']);
    }
}
