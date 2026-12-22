<?php

namespace AppBundle\Controller\Admin;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Sylius\OrderRepository;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Service\Loyalty\LoyaltyPointsManager;
use AppBundle\Service\Loyalty\LoyaltyProgramStatus;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CustomerController extends AbstractController
{
    private const ITEMS_PER_PAGE = 20;

    #[Route('/admin/customers/{id}', name: 'admin_customer', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function __invoke(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        PaginatorInterface $paginator,
        LoyaltyProgramStatus $loyaltyProgramStatus,
        LoyaltyPointsManager $loyaltyPointsManager,
        #[Autowire(service: 'recommender.client')] HttpClientInterface $recommenderClient,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $customer = $em->find(Customer::class, $id);
        if (null === $customer) {
            throw $this->createNotFoundException();
        }

        /** @var OrderRepository */
        $orderRepo = $em->getRepository(Order::class);

        $ordersQb = $orderRepo->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->andWhere('o.state != :cart')
            ->setParameter('customer', $customer)
            ->setParameter('cart', Order::STATE_CART)
            ->orderBy('o.createdAt', 'DESC');

        $orders = $paginator->paginate(
            $ordersQb,
            $request->query->getInt('page', 1),
            self::ITEMS_PER_PAGE
        );

        $insights = $orderRepo->getCustomerInsights($customer);

        $calendarRows = $em->getConnection()->executeQuery(
            "SELECT TO_CHAR(o.created_at, 'YYYY-MM-DD') AS day, SUM(o.total) AS value
             FROM sylius_order o
             WHERE o.customer_id = :id
               AND o.state != 'cart'
               AND EXISTS (SELECT 1 FROM sylius_order_vendor ov WHERE ov.order_id = o.id)
             GROUP BY TO_CHAR(o.created_at, 'YYYY-MM-DD')
             ORDER BY day",
            ['id' => $id]
        )->fetchAllAssociative();

        $calendarData = array_map(
            fn($r) => ['day' => $r['day'], 'value' => (int) $r['value']],
            $calendarRows
        );
        $calendarFrom = date('Y-01-01', strtotime('-1 year'));
        $calendarTo   = date('Y-12-31');

        $recommendedRestaurants = $this->fetchRecommendations(
            $id, 'restaurant', $recommenderClient, $em, LocalBusiness::class
        );
        $recommendedProducts = $this->fetchRecommendations(
            $id, 'product', $recommenderClient, $em, Product::class
        );

        // Null, not 0, while the program isn't enabled for this deployment:
        // the template leaves the tile out entirely rather than showing an
        // empty balance for a program that doesn't exist here.
        $loyaltyPointsBalance = $loyaltyProgramStatus->isEnvEnabled()
            ? $loyaltyPointsManager->getBalance($customer)
            : null;

        return $this->render('admin/customer.html.twig', [
            'customer'                 => $customer,
            'orders'                   => $orders,
            'number_of_orders'         => $insights['numberOfOrders'],
            'average_order_total'      => $insights['averageOrderTotal'],
            'first_ordered_at'         => $insights['firstOrderedAt'],
            'last_ordered_at'          => $insights['lastOrderedAt'],
            'favorite_restaurant'      => $insights['favoriteRestaurant'],
            'recommended_restaurants'  => $recommendedRestaurants,
            'recommended_products'     => $recommendedProducts,
            'calendar_data'            => $calendarData,
            'calendar_from'            => $calendarFrom,
            'calendar_to'              => $calendarTo,
            'loyalty_points_balance'   => $loyaltyPointsBalance,
        ]);
    }

    private function fetchRecommendations(
        int $customerId,
        string $type,
        HttpClientInterface $recommenderClient,
        EntityManagerInterface $em,
        string $entityClass,
    ): array {
        try {
            $response = $recommenderClient->request('GET', '/recommendations', [
                'query' => ['customer' => "/api/customers/{$customerId}", 'type' => $type, 'n' => 5],
            ]);
            $iris = $response->toArray()['recommendations'] ?? [];
        } catch (\Throwable) {
            return [];
        }

        if (empty($iris)) {
            return [];
        }

        $ids = array_filter(array_map(fn(string $iri) => (int) basename($iri), $iris));

        return $em->getRepository($entityClass)->findBy(['id' => $ids, 'enabled' => true]);
    }
}
