<?php

namespace AppBundle\Controller\Admin;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Zelty\ApiLog;
use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyConnectService;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

class ZeltyController extends AbstractController
{
    public function __construct(
        private readonly ZeltyClient $zeltyClient,
        private readonly ZeltyConnectService $zeltyConnectService,
        private readonly EntityManagerInterface $entityManager,
        private readonly ZeltyDeliveryFeeDish $deliveryFeeDish,
    ) {}

    #[Route('/admin/restaurant/{id}/zelty/connect', name: 'admin_restaurant_zelty_connect', methods: ['POST'])]
    public function connect(LocalBusiness $restaurant, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $data = json_decode($request->getContent(), true);
        $apiKey = is_array($data) ? trim((string) ($data['apiKey'] ?? '')) : '';

        // "•" is the placeholder shown for an already saved key — reject it as-is.
        if ($apiKey === '' || str_contains($apiKey, '•') || str_contains($apiKey, '*')) {
            return new JsonResponse(['error' => 'missing_or_masked_key'], 400);
        }

        try {
            $this->zeltyConnectService->connect($restaurant, $apiKey);
        } catch (ClientExceptionInterface $e) {
            return new JsonResponse(['error' => 'invalid_key'], 422);
        } catch (ExceptionInterface $e) {
            return new JsonResponse(['error' => 'zelty_unreachable'], 502);
        }

        $this->entityManager->flush();

        return new JsonResponse(['status' => 'connected']);
    }

    #[Route('/admin/restaurant/{id}/zelty/logs', name: 'admin_restaurant_zelty_logs', methods: ['GET'])]
    public function logs(LocalBusiness $restaurant, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $limit = min(max($request->query->getInt('limit', 25), 1), 100);
        $offset = max($request->query->getInt('offset'), 0);

        $qb = $this->entityManager->getRepository(ApiLog::class)->createQueryBuilder('l');
        $qb
            // Brand-wide webhooks (dish.update…) carry no restaurant: Zelty does not
            // tell us which shop they belong to, so they are shown everywhere.
            ->andWhere($qb->expr()->orX('l.restaurant = :restaurant', 'l.restaurant IS NULL'))
            ->setParameter('restaurant', $restaurant)
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit + 1)
            ->setFirstResult($offset);

        $logs = $qb->getQuery()->getResult();

        $hasMore = count($logs) > $limit;
        $logs = array_slice($logs, 0, $limit);

        return new JsonResponse([
            'hasMore' => $hasMore,
            'logs'    => array_map(fn(ApiLog $log) => [
                'id'           => $log->getId(),
                'createdAt'    => $log->getCreatedAt()?->format(\DateTimeInterface::ATOM),
                'direction'    => $log->getDirection(),
                'method'       => $log->getMethod(),
                'endpoint'     => $log->getEndpoint(),
                'statusCode'   => $log->getStatusCode(),
                'durationMs'   => $log->getDurationMs(),
                'requestBody'  => $log->getRequestBody(),
                'responseBody' => $log->getResponseBody(),
                'error'        => $log->getError(),
                'successful'   => $log->isSuccessful(),
                'events'       => $log->getEvents(),
            ], $logs),
        ]);
    }

    #[Route('/admin/restaurant/{id}/zelty/dishes', name: 'admin_restaurant_zelty_dishes', methods: ['GET'])]
    public function dishes(LocalBusiness $restaurant): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$restaurant->hasZeltyApiKey()) {
            return new JsonResponse([]);
        }

        $this->zeltyClient->setRestaurant($restaurant);
        $dishes = $this->zeltyClient->getDishes();

        usort($dishes, fn($a, $b) => strcmp($a['name'] ?? '', $b['name'] ?? ''));

        return new JsonResponse(array_values(array_map(
            fn($d) => ['id' => $d['id'], 'name' => $d['name']],
            $dishes
        )));
    }

    #[Route('/admin/restaurant/{id}/zelty/transaction-methods', name: 'admin_restaurant_zelty_transaction_methods', methods: ['GET'])]
    public function transactionMethods(LocalBusiness $restaurant): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$restaurant->hasZeltyApiKey()) {
            return new JsonResponse([]);
        }

        $this->zeltyClient->setRestaurant($restaurant);

        try {
            $methods = $this->zeltyClient->getTransactionMethods();
        } catch (ExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], 502);
        }

        // A method disabled on the till cannot take a payment
        $methods = array_filter($methods, fn($m) => !($m['disable'] ?? false));

        usort($methods, fn($a, $b) => strcmp($a['name'] ?? '', $b['name'] ?? ''));

        // A till can hold several methods sharing a name. We send Zelty the name,
        // not the id, so those are indistinguishable here — list each name once.
        $names = array_values(array_unique(array_filter(
            array_map(fn($m) => $m['name'] ?? null, $methods)
        )));

        return new JsonResponse(array_map(fn($name) => ['name' => $name], $names));
    }

    #[Route('/admin/restaurant/{id}/zelty/delivery-dish', name: 'admin_restaurant_zelty_create_delivery_dish', methods: ['POST'])]
    public function createDeliveryDish(LocalBusiness $restaurant): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$restaurant->hasZeltyApiKey()) {
            return new JsonResponse(['error' => 'No Zelty API key configured'], 400);
        }

        $this->zeltyClient->setRestaurant($restaurant);

        try {
            $dishId = $this->deliveryFeeDish->create($restaurant);
        } catch (ExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], 502);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }

        $this->entityManager->flush();

        return new JsonResponse(['id' => $dishId, 'name' => ZeltyDeliveryFeeDish::NAME]);
    }

    /**
     * Turns the order push on or off for a restaurant.
     *
     * Switching it on is gated on a delivery fee dish Zelty actually knows:
     * without one, every order from the shop is refused — and because the push
     * runs in a worker, the refusal is invisible until someone notices the till
     * is empty. Switching it off is always allowed, so a shop in trouble can be
     * taken out of the flow without the gate getting in the way.
     */
    #[Route('/admin/restaurant/{id}/zelty/orders-enabled', name: 'admin_restaurant_zelty_orders_enabled', methods: ['POST'])]
    public function ordersEnabled(LocalBusiness $restaurant, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $data = json_decode($request->getContent(), true);
        $enabled = is_array($data) && ($data['enabled'] ?? false) === true;

        if ($enabled) {
            if (!$restaurant->hasZeltyApiKey()) {
                return new JsonResponse(['error' => 'missing_api_key'], 422);
            }

            if ($restaurant->getZeltyDeliveryFeeDishId() === null) {
                return new JsonResponse(['error' => 'missing_delivery_fee_dish'], 422);
            }

            $this->zeltyClient->setRestaurant($restaurant);

            try {
                $exists = $this->deliveryFeeDish->exists($restaurant);
            } catch (ExceptionInterface $e) {
                return new JsonResponse(['error' => 'zelty_unreachable'], 502);
            }

            if (!$exists) {
                return new JsonResponse(['error' => 'unknown_delivery_fee_dish'], 422);
            }
        }

        $restaurant->setZeltyOrdersEnabled($enabled);
        $this->entityManager->flush();

        return new JsonResponse(['enabled' => $enabled]);
    }
}
