<?php

namespace AppBundle\Integration\Zelty;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\Sylius\ProductRepository;
use AppBundle\Integration\Zelty\Dto\ZeltyDishWebhookPayload;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ZeltyDishWebhookProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly EntityManagerInterface $em,
        private readonly ZeltyActivityRecorder $activityRecorder,
        private readonly ZeltyRestaurantResolver $restaurantResolver,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        if (!$data instanceof ZeltyDishWebhookPayload) {
            return new JsonResponse(['status' => 'success']);
        }

        // Zelty broadcasts brand-wide: work out whether this event is even
        // about one of our shops before touching anything.
        $restaurant = $this->restaurantResolver->resolve($data->restaurantId);

        if ($restaurant === null && !$this->restaurantResolver->mayFallBackToUnscopedLookup()) {
            return new JsonResponse(['status' => 'ignored']);
        }

        match ($data->eventName) {
            'dish.update'              => $this->handleDishUpdate($data->data['dishes'] ?? [], $restaurant),
            'dish.delete'              => $this->handleDishDelete($data->data['dishes'] ?? [], $restaurant),
            'dish.availability_update' => $this->handleAvailabilityUpdate($data->data, $restaurant),
            default                    => null,
        };

        $this->em->flush();

        return new JsonResponse(['status' => 'success']);
    }

    private function handleDishUpdate(array $dishes, ?LocalBusiness $restaurant): void
    {
        foreach ($dishes as $dish) {
            $product = $this->productRepository->findByZeltyItemId((string) $dish['id'], $restaurant);
            if ($product === null) {
                continue;
            }
            $product->setZeltyBlocked(Product::ZELTY_STATE_DISABLED, (bool) ($dish['disable'] ?? false));
            $product->setEnabled($product->isZeltyAvailable());
            $enabled = $product->isEnabled();
            $this->recordProductEvent(
                $enabled ? ZeltyActivityRecorder::PRODUCT_ENABLED : ZeltyActivityRecorder::PRODUCT_DISABLED,
                $product
            );
        }
    }

    private function handleDishDelete(array $dishes, ?LocalBusiness $restaurant): void
    {
        foreach ($dishes as $dish) {
            $product = $this->productRepository->findByZeltyItemId((string) $dish['id'], $restaurant);
            if ($product === null) {
                continue;
            }
            $product->setZeltyBlocked(Product::ZELTY_STATE_DELETED, true);
            $product->setEnabled(false);
            $this->recordProductEvent(ZeltyActivityRecorder::PRODUCT_DELETED, $product);
        }
    }

    private function handleAvailabilityUpdate(array $data, ?LocalBusiness $restaurant): void
    {
        if (!isset($data['id_dish'])) {
            return;
        }

        $product = $this->productRepository->findByZeltyItemId((string) $data['id_dish'], $restaurant);
        if ($product === null) {
            return;
        }

        $inStock = !($data['outofstock'] ?? false);
        $product->setZeltyBlocked(Product::ZELTY_STATE_OUT_OF_STOCK, !$inStock);
        $product->setEnabled($product->isZeltyAvailable());
        $this->recordProductEvent(
            $inStock ? ZeltyActivityRecorder::PRODUCT_IN_STOCK : ZeltyActivityRecorder::PRODUCT_OUT_OF_STOCK,
            $product
        );
    }

    private function recordProductEvent(string $type, Product $product): void
    {
        $this->activityRecorder->setRestaurantId($product->getRestaurant()?->getId());
        $this->activityRecorder->record($type, [
            'id'   => $product->getId(),
            'name' => $product->getName(),
        ]);
    }
}
