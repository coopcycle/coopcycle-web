<?php

namespace AppBundle\Controller;

use ACSEO\TypesenseBundle\Finder\CollectionFinderInterface;
use ACSEO\TypesenseBundle\Finder\TypesenseQuery;
use ApiPlatform\Api\IriConverterInterface;
use ApiPlatform\Metadata\GetCollection;
use AppBundle\Annotation\HideSoftDeleted;
use AppBundle\Api\Dto\ResourceApplication;
use AppBundle\Controller\Utils\AccessControlTrait;
use AppBundle\Controller\Utils\AdminDashboardTrait;
use AppBundle\Controller\Utils\DeliveryTrait;
use AppBundle\Controller\Utils\IncidentTrait;
use AppBundle\Controller\Utils\TransporterTrait;
use AppBundle\Controller\Utils\InjectAuthTrait;
use AppBundle\Controller\Utils\OrderTrait;
use AppBundle\Controller\Utils\RestaurantTrait;
use AppBundle\Controller\Utils\StoreTrait;
use AppBundle\Controller\Utils\UserTrait;
use AppBundle\CubeJs\TokenFactory as CubeJsTokenFactory;
use AppBundle\Entity\ApiApp;
use AppBundle\Entity\Sylius\ArbitraryPrice;
use AppBundle\Entity\User;
use AppBundle\Entity\Cuisine;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\DeliveryRepository;
use AppBundle\Entity\ImportQueue;
use AppBundle\Import\ImportRegistry;
use AppBundle\Entity\EmployeeProfile;
use AppBundle\Entity\EmployeeProfileRepository;
use AppBundle\Entity\HolidayRequestRepository;
use AppBundle\Entity\Hub;
use AppBundle\Entity\BusinessAccount;
use AppBundle\Entity\BusinessAccountInvitation;
use AppBundle\Entity\Invitation;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\LocalBusinessRepository;
use AppBundle\Entity\LocalBusiness\Collection as ShopCollection;
use AppBundle\Entity\PackageSet;
use AppBundle\Entity\Restaurant\Pledge;
use AppBundle\Entity\BusinessRestaurantGroup;
use AppBundle\Entity\Store;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Sylius\TaxRate;
use AppBundle\Entity\Tag;
use AppBundle\Entity\Task;
use AppBundle\Entity\TimeSlot;
use AppBundle\Entity\UI\HomepageBlock;
use AppBundle\Entity\Woopit\WoopitIntegration;
use AppBundle\Entity\Zone;
use AppBundle\Form\AttachToOrganizationType;
use AppBundle\Form\ApiAppType;
use AppBundle\Form\BannerType;
use AppBundle\Form\CustomizeType;
use AppBundle\Form\DataExportType;
use AppBundle\Form\ImportType;
use AppBundle\Service\ImportStatusManager;
use AppBundle\Spreadsheet\Column\ColumnDetector;
use AppBundle\Spreadsheet\DeliverySpreadsheetParser;
use AppBundle\Form\EmbedSettingsType;
use AppBundle\Form\EmployeeProfileType;
use AppBundle\Form\GeoJSONUploadType;
use AppBundle\Form\HubType;
use AppBundle\Form\FailureReasonSetType;
use AppBundle\Form\BusinessAccountType;
use AppBundle\Form\WoopitIntegrationType;
use AppBundle\Form\InviteUserType;
use AppBundle\Form\MaintenanceType;
use AppBundle\Form\MercadopagoLivemodeType;
use AppBundle\Form\Model\Promotion as PromotionDto;
use AppBundle\Form\NewCustomOrderType;
use AppBundle\Form\OrderExportType;
use AppBundle\Form\OrderType;
use AppBundle\Form\PackageSetType;
use AppBundle\Form\PricingRuleSetType;
use AppBundle\Form\BusinessRestaurantGroupType;
use AppBundle\Form\SettingsType;
use AppBundle\Form\StripeLivemodeType;
use AppBundle\Form\Type\TimeSlotChoiceType;
use AppBundle\Form\Sylius\Promotion\CreditNoteType;
use AppBundle\Form\TimeSlotType;
use AppBundle\Form\UpdateProfileType;
use AppBundle\Form\UsersExportType;
use AppBundle\Form\ZoneCollectionType;
use AppBundle\Message\ExportOrders;
use AppBundle\Pricing\PricingManager;
use AppBundle\Serializer\ApplicationsNormalizer;
use AppBundle\Service\ActivityManager;
use AppBundle\Service\CustomerMerger;
use AppBundle\Service\DeliveryManager;
use AppBundle\Service\EmailManager;
use AppBundle\Service\OrderManager;
use AppBundle\Service\PackageSetManager;
use AppBundle\Service\PriceHelper;
use AppBundle\Service\PricingRuleSetManager;
use AppBundle\Service\RfmSegmentCalculator;
use AppBundle\Service\SettingsManager;
use AppBundle\Service\TagManager;
use AppBundle\Service\TimeSlotManager;
use AppBundle\Sylius\Customer\CustomerInterface;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Sylius\Order\OrderFactory;
use AppBundle\Validator\Constraints\GuestCustomerWithSameEmailExists;
use AppBundle\Utils\Settings;
use AppBundle\SearchQuery\Orders as OrdersSearchQuery;
use Carbon\Carbon;
use Cocur\Slugify\SlugifyInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Query\Expr;
use Hashids\Hashids;
use League\Flysystem\Filesystem;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Util\TokenGenerator as TokenGeneratorInterface;
use Nucleos\UserBundle\Util\Canonicalizer as CanonicalizerInterface;
use Nucleos\ProfileBundle\Mailer\Mail\RegistrationMail;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Redis;
use Sylius\Bundle\OrderBundle\NumberAssigner\OrderNumberAssignerInterface;
use Sylius\Bundle\PromotionBundle\Form\Type\PromotionCouponType;
use Sylius\Component\Order\Repository\OrderRepositoryInterface;
use Sylius\Component\Promotion\Factory\PromotionCouponFactoryInterface;
use Sylius\Component\Promotion\Model\PromotionCouponInterface;
use Sylius\Component\Promotion\Model\PromotionInterface;
use Sylius\Component\Promotion\Repository\PromotionCouponRepositoryInterface;
use Sylius\Component\Promotion\Repository\PromotionRepositoryInterface;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Sylius\Component\Taxation\Model\TaxCategoryInterface;
use Sylius\Component\Taxation\Resolver\TaxRateResolverInterface;
use Sylius\Component\Taxation\Repository\TaxCategoryRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client as OAuth2Client;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Vich\UploaderBundle\Templating\Helper\UploaderHelperInterface;
use Twig\Environment as TwigEnvironment;
use phpcent\Client as CentrifugoClient;
use AppBundle\Service\EmailTemplateManager;
use NotFloran\MjmlBundle\Renderer\RendererInterface;
use Symfony\Component\Mailer\MailerInterface;

class AdminController extends AbstractController
{
    const ITEMS_PER_PAGE = 20;

    use AccessControlTrait;
    use AdminDashboardTrait;
    use DeliveryTrait;
    use OrderTrait;
    use RestaurantTrait;
    use StoreTrait;
    use UserTrait;
    use IncidentTrait;
    use TransporterTrait;
    use InjectAuthTrait;

    protected function getRestaurantRoutes()
    {
        return [
            'restaurants' => 'admin_restaurants',
            'restaurant' => 'admin_restaurant',
            'menu_taxons' => 'admin_restaurant_menu_taxons',
            'menu_taxon' => 'admin_restaurant_menu_taxon',
            'products' => 'admin_restaurant_products',
            'product_options' => 'admin_restaurant_product_options',
            'product_new' => 'admin_restaurant_product_new',
            'dashboard' => 'admin_restaurant_dashboard',
            'planning' => 'admin_restaurant_planning',
            'stripe_oauth_redirect' => 'admin_restaurant_stripe_oauth_redirect',
            'preparation_time' => 'admin_restaurant_preparation_time',
            'stats' => 'admin_restaurant_stats',
            'deposit_refund' => 'admin_restaurant_deposit_refund',
            'promotions' => 'admin_restaurant_promotions',
            'promotion_new' => 'admin_restaurant_new_promotion',
            'promotion' => 'admin_restaurant_promotion',
            'promotion_coupon' => 'admin_restaurant_promotion_coupon',
            'promotion_archive' => 'admin_restaurant_archive_promotion',
            'promotion_feature' => 'admin_restaurant_feature_promotion',
            'product_option_preview' => 'admin_restaurant_product_option_preview',
            'reusable_packaging_new' => 'admin_restaurant_new_reusable_packaging',
            'mercadopago_oauth_redirect' => 'admin_restaurant_mercadopago_oauth_redirect',
            'mercadopago_oauth_remove' => 'admin_restaurant_mercadopago_oauth_remove',
            'image_from_pixabay' => 'admin_restaurant_image_from_pixabay',
        ];
    }

    /**
     * @param \AppBundle\Entity\Sylius\OrderRepository $orderRepository
     */
    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
        protected TranslatorInterface $translator,
        protected EntityManagerInterface $entityManager,
        protected PromotionCouponRepositoryInterface $promotionCouponRepository,
        protected FactoryInterface $promotionRuleFactory,
        protected FactoryInterface $promotionFactory,
        protected HttpClientInterface $browserlessClient,
        protected UploaderHelperInterface $uploaderHelper,
        protected bool $optinExportUsersEnabled,
        protected CollectionFinderInterface $typesenseShopsFinder,
        protected Filesystem $incidentImagesFilesystem,
        protected Filesystem $edifactFilesystem,
        protected string $platformLocale,
        protected PricingRuleSetManager $pricingRuleSetManager,
        protected JWTTokenManagerInterface $JWTTokenManager,
        protected TimeSlotManager $timeSlotManager,
        protected NormalizerInterface $normalizer,
        protected SerializerInterface $serializer,
        protected string $environment,
        protected LoggerInterface $logger,
        protected bool $rdcEnabled = false,
    )
    {}

    #[Route(path: '/admin', name: 'admin_index')]
    public function indexAction()
    {
        return $this->redirectToRoute('admin_dashboard');
    }

    protected function getOrderList(Request $request, Response $response,
        PaginatorInterface $paginator,
        OrdersSearchQuery $ordersSearchQuery,
        string $searchQueryString)
    {
        $qb = $ordersSearchQuery->search(
            $searchQueryString,
            $this->orderRepository->createOptimizedQueryBuilder('o')
        );

        $qb->addOrderBy('LOWER(o.shippingTimeRange)', 'DESC');

        $perPage = self::ITEMS_PER_PAGE;
        if ($request->query->has('per_page')) {
            $perPage = $request->query->getInt('per_page');
            $response->headers->setCookie(new Cookie('__per_page', $perPage));
        } elseif ($request->cookies->has('__per_page')) {
            $perPage = $request->cookies->getInt('__per_page');
        }

        return $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            $perPage,
            [
                PaginatorInterface::DISTINCT => false,
            ]
        );
    }

    public function orderListAction(Request $request,
        TranslatorInterface $translator,
        PaginatorInterface $paginator,
        CubeJsTokenFactory $tokenFactory,
        MessageBusInterface $messageBus,
        OrdersSearchQuery $ordersSearchQuery
    )
    {
        $response = new Response();

        // On the very first load (no "q" param at all, not even empty),
        // default to hiding cancelled orders. Once the user has touched
        // the search bar - including clearing it - their query is respected as-is.
        $searchQueryString = $request->query->has('q')
            ? $request->query->get('q')
            : '-state:cancelled';

        $parameters = [
            'orders' => $this->getOrderList($request, $response, $paginator, $ordersSearchQuery, $searchQueryString),
            'routes' => $request->attributes->get('routes'),
            'search_query' => $searchQueryString,
        ];

        if ($this->isGranted('ROLE_ADMIN')) {

            $orderExportForm = $this->createForm(OrderExportType::class);
            $orderExportForm->handleRequest($request);

            if ($orderExportForm->isSubmitted() && $orderExportForm->isValid()) {

                $start = $orderExportForm->get('start')->getData();
                $end = $orderExportForm->get('end')->getData();

                $withMessenger = $orderExportForm->has('messenger') && $orderExportForm->get('messenger')->getData();

                //HERE
                $envelope = $messageBus->dispatch(new ExportOrders(
                    $start,
                    $end,
                    $withMessenger
                ));

                /** @var HandledStamp $handledStamp */
                $handledStamp = $envelope->last(HandledStamp::class);
                $stats = $handledStamp->getResult();

                if (is_null($stats)) {
                    $this->addFlash('error', $translator->trans('order.export.empty'));

                    return $this->redirectToRoute($request->attributes->get('_route'));
                }

                $filename = sprintf('coopcycle-orders-%s-%s.csv', $start->format('Y-m-d'), $end->format('Y-m-d'));

                $response = new Response($stats);
                $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                    ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                    $filename
                ));

                return $response;
            }

            $parameters['order_export_form'] = $orderExportForm->createView();
            $parameters['cube_token'] = $tokenFactory->createToken();
        }

        return $this->render($request->attributes->get('template'), $this->auth($parameters), $response);
    }

    #[Route(path: '/admin/orders/{id}', name: 'admin_order')]
    public function orderAction(
        $id,
        Request $request,
        OrderManager $orderManager,
        DeliveryManager $deliveryManager,
        EmailManager $emailManager
    )
    {
        /** @var OrderInterface|null $order */
        $order = $this->orderRepository->find($id);

        if (!$order) {
            throw $this->createNotFoundException(sprintf('Order #%d does not exist', $id));
        }

        $emailForm = $this->createFormBuilder([])
            ->add('email', EmailType::class)
            ->getForm();

        $emailForm->handleRequest($request);

        if ($emailForm->isSubmitted() && $emailForm->isValid()) {
            $email = $emailForm->get('email')->getData();

            $message = $emailManager->createOrderPaymentMessage($order);

            $emailManager->sendTo($message, $email);

            $this->addFlash(
                'notice',
                $this->translator->trans('orders.payment_link.sent')
            );

            return $this->redirectToRoute('admin_order', ['id' => $id]);
        }

        $form = $this->createForm(OrderType::class, $order);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->getClickedButton()) {

                if ('accept' === $form->getClickedButton()->getName()) {
                    $orderManager->accept($order);
                }

                if ('fulfill' === $form->getClickedButton()->getName()) {
                    if ($order->hasVendor()) {
                        throw new BadRequestHttpException(sprintf('Order #%d should not be fulfilled directly', $order->getId()));
                    }

                    $orderManager->fulfill($order);
                }

                if ('refuse' === $form->getClickedButton()->getName()) {
                    $orderManager->refuse($order);
                }

                if ('cancel' === $form->getClickedButton()->getName()) {
                    $orderManager->cancel($order);
                }

                $this->entityManager->flush();

                return $this->redirectToRoute('admin_orders');
            }
        }

        // When the order is in state "new", it does not have a delivery
        $delivery = $order->getDelivery();
        if (!$order->isTakeaway() && null === $delivery) {
            $delivery = $deliveryManager->createFromOrder($order);
        }

        $this->entityManager->getFilters()->enable('soft_deleteable');
        $stores = $this->entityManager->getRepository(Store::class)->findBy([], ['name' => 'ASC']);
        $this->entityManager->getFilters()->disable('soft_deleteable');

        return $this->render('order/item.html.twig', $this->auth([
            'layout' => 'admin.html.twig',
            'order' => $order,
            'delivery' => $delivery,
            'form' => $form->createView(),
            'email_form' => $emailForm->createView(),
            'stores' => $stores,
            'routes' => $this->getDeliveryRoutes(),
        ]));
    }

    public function foodtechDashboardAction($date, Request $request, Redis $redis, IriConverterInterface $iriConverter, NormalizerInterface $normalizer)
    {
        if ($request->query->has('order')) {
            $order = $request->query->get('order');
            if (is_numeric($order)) {
                return $this->redirectToRoute($request->attributes->get('_route'), [
                    'date' => $date,
                    'order' => $iriConverter->getIriFromResource(Order::class, context: ['uri_variables' => ['id' => $order]])
                ], 301);
            }
        }

        $date = new \DateTime($date);

        $orders = $this->orderRepository->findOrdersByDate($date);

        $ordersNormalized = $normalizer->normalize($orders, 'jsonld', [
            'resource_class' => Order::class,
            'operation' => new GetCollection(),
            'groups' => ['foodtech_order_minimal']
        ]);

        $preparationDelay = $redis->get('foodtech:dispatch_delay_for_pickup');
        if (!$preparationDelay) {
            $preparationDelay = 0;
        }

        return $this->render('admin/foodtech_dashboard.html.twig', [
            'orders' => $orders,
            'date' => $date,
            'orders_normalized' => $ordersNormalized,
            'initial_order' => $request->query->get('order'),
            'routes' => $request->attributes->get('routes'),
            'preparation_delay' => intval($preparationDelay),
        ]);
    }

    public function foodtechSettingsAction(Request $request, Redis $redis)
    {
        $preparationDelay = $request->request->get('preparation_delay', 0);
        if (0 === $preparationDelay) {
            $redis->del('foodtech:dispatch_delay_for_pickup');
        } else {
            $redis->set('foodtech:dispatch_delay_for_pickup', $preparationDelay);
        }

        $this->logger->info(sprintf('Set foodtech delay to %s', strval($preparationDelay)));

        return new JsonResponse([
            'preparation_delay' => $preparationDelay,
        ]);
    }

    #[Route(path: '/admin/users', name: 'admin_users')]
    public function usersAction(Request $request,
        PaginatorInterface $paginator,
        EntityManagerInterface $entityManager,
        SerializerInterface $serializer,
        RfmSegmentCalculator $rfmSegmentCalculator)
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            return new RedirectResponse($this->generateUrl('admin_users_invite'));
        }
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $qb = $entityManager
            ->getRepository(Customer::class)
            ->createQueryBuilder('c');

        $qb->leftJoin(User::class, 'u', Expr\Join::WITH, 'c.id = u.customer');

        if (!$request->query->has('filterField') || $request->query->get('filterField') !== 'u.enabled') {
            $qb->andWhere('u.enabled = :enabled');
            $qb->setParameter('enabled', true);
        }

        $customers = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            self::ITEMS_PER_PAGE,
            [
                PaginatorInterface::DEFAULT_SORT_FIELD_NAME => 'c.id',
                PaginatorInterface::DEFAULT_SORT_DIRECTION => 'desc',
                PaginatorInterface::SORT_FIELD_ALLOW_LIST => ['u.username', 'c.id'],
                PaginatorInterface::FILTER_FIELD_ALLOW_LIST => ['u.roles', 'u.username', 'u.enabled']
            ]
        );

        $attributes = [];

        $countOrders = $this->orderRepository->createQueryBuilder('o');
        $countOrders->select('COUNT(o)');
        $countOrders->andWhere('o.customer = :customer');
        $countOrders->andWhere('o.state != :state');

        $lastOrder = $this->orderRepository->createQueryBuilder('o');
        $lastOrder->andWhere('o.customer = :customer');
        $lastOrder->andWhere('o.state != :state');
        $lastOrder->orderBy('o.updatedAt', 'DESC');
        $lastOrder->setMaxResults(1);

        foreach ($customers as $customer) {
            $key = $customer->getEmailCanonical();

            $countOrders->setParameter('customer', $customer);
            $countOrders->setParameter('state', OrderInterface::STATE_CART);

            $attributes[$key]['orders_count'] = $countOrders->getQuery()->getSingleScalarResult();

            $lastOrder->setParameter('customer', $customer);
            $lastOrder->setParameter('state', OrderInterface::STATE_CART);

            $attributes[$key]['last_order'] = $lastOrder->getQuery()->getOneOrNullResult();
        }

        $parameters = [
            'customers' => $customers,
            'attributes' => $attributes,
            'optin_export_users_enabled' => $this->optinExportUsersEnabled,
        ];

        if ($this->optinExportUsersEnabled) {

            $usersExportForm = $this->createForm(UsersExportType::class);
            $usersExportForm->handleRequest($request);

            if ($usersExportForm->isSubmitted() && $usersExportForm->isValid()) {
                $optinSelected = $usersExportForm->get('optins')->getData();

                $optinsQB = $entityManager
                    ->getRepository(User::class)
                    ->createQueryBuilder('u')
                    ->select('u.username, u.email')
                    ->innerJoin('u.optinConsents', 'oc')
                    ->where('oc.type = :optin and oc.accepted = true')
                    ->setParameter('optin', $optinSelected);

                $optinsResult = $optinsQB->getQuery()->getResult();

                $segmentsByUsername = $rfmSegmentCalculator->getSegmentsByUsername();

                foreach ($optinsResult as $i => $row) {
                    $optinsResult[$i]['rfm_segment'] = $segmentsByUsername[$row['username']] ?? '';
                }

                $csv = $serializer->serialize($optinsResult, 'csv');

                $filename = sprintf('coopcycle-users-for-%s-.csv', $optinSelected);

                $response = new Response($csv);
                $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                    ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                    $filename
                ));

                return $response;
            }

            $parameters['users_export_form'] = $usersExportForm->createView();
        }

        return $this->render('admin/users.html.twig', $parameters);
    }

    #[Route(path: '/admin/users/invite', name: 'admin_users_invite')]
    public function inviteUserAction(
        Request $request,
        EmailManager $emailManager,
        TokenGeneratorInterface $tokenGenerator,
        EntityManagerInterface $objectManager,
        CanonicalizerInterface $canonicalizer
    )
    {
        $form = $this->createForm(InviteUserType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $invitation = $form->getData();

            $roles = $form->get('roles')->getData();

            $restaurants = [];
            $stores = [];
            if ($form->has('restaurants')) {
                $restaurants = $form->get('restaurants')->getData();
            }
            if ($form->has('stores')) {
                $stores = $form->get('stores')->getData();
            }

            // Prevent non admin user to invite users as admin
            if (!$this->isGranted('ROLE_ADMIN')) {
                $roles = array_diff($roles, ['ROLE_ADMIN']);
            }
            foreach ($roles as $role) {
                $invitation->addRole($role);
            }



            foreach ($restaurants as $restaurant) {
                $invitation->addRestaurant($restaurant);
                $invitation->addRole('ROLE_RESTAURANT');
            }

            foreach ($stores as $store) {
                $invitation->addStore($store);
                $invitation->addRole('ROLE_STORE');
            }

            // TODO Check if already invited
            // TODO Check if same email already exists

            $invitation->setEmail($canonicalizer->canonicalize($invitation->getEmail()));
            $invitation->setUser($this->getUser());
            $invitation->setCode($tokenGenerator->generateToken());

            $objectManager->persist($invitation);
            $objectManager->flush();

            // Send invitation email
            $message = $emailManager->createInvitationMessage($invitation);
            $emailManager->sendTo($message, $invitation->getEmail());
            $invitation->setSentAt(new \DateTime());

            $objectManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('basics.send_invitation.confirm')
            );

            return $this->redirectToRoute('admin_users');
        }

        return $this->render('admin/user_invite.html.twig', [
            'form' => $form->createView(),
            'invitations' => $this->getPendingInvitations($objectManager),
        ]);
    }

    /**
     * Invitations which have been sent but not accepted yet ; accepted
     * invitations are removed when the user defines their password.
     *
     * @return array<int, array{invitation: Invitation, roles: string[], restaurants: LocalBusiness[], stores: Store[]}>
     */
    private function getPendingInvitations(EntityManagerInterface $objectManager): array
    {
        $invitations = $objectManager->getRepository(Invitation::class)
            ->createQueryBuilder('i')
            // Business account invitations have their own lifecycle,
            // they are not sent from this page
            ->leftJoin(BusinessAccountInvitation::class, 'bai', Expr\Join::WITH, 'bai.invitation = i')
            ->andWhere('bai.id IS NULL')
            ->addOrderBy('i.sentAt', 'DESC')
            ->addOrderBy('i.email', 'ASC')
            ->getQuery()
            ->getResult();

        if (empty($invitations)) {
            return [];
        }

        $restaurantIds = [];
        $storeIds = [];
        foreach ($invitations as $invitation) {
            $grants = $invitation->getGrants();
            $restaurantIds = array_merge($restaurantIds, $grants['restaurants'] ?? []);
            $storeIds = array_merge($storeIds, $grants['stores'] ?? []);
        }

        $restaurants = [];
        if (!empty($restaurantIds)) {
            foreach ($objectManager->getRepository(LocalBusiness::class)->findBy(['id' => array_unique($restaurantIds)]) as $restaurant) {
                $restaurants[$restaurant->getId()] = $restaurant;
            }
        }

        $stores = [];
        if (!empty($storeIds)) {
            foreach ($objectManager->getRepository(Store::class)->findBy(['id' => array_unique($storeIds)]) as $store) {
                $stores[$store->getId()] = $store;
            }
        }

        return array_map(function(Invitation $invitation) use ($restaurants, $stores) {

            $grants = $invitation->getGrants();

            return [
                'invitation' => $invitation,
                'roles' => $grants['roles'] ?? [],
                'restaurants' => array_values(array_intersect_key($restaurants, array_flip($grants['restaurants'] ?? []))),
                'stores' => array_values(array_intersect_key($stores, array_flip($grants['stores'] ?? []))),
            ];
        }, $invitations);
    }

    #[Route(path: '/admin/user/{username}', name: 'admin_user_details')]
    public function userAction($username, Request $request, UserManagerInterface $userManager)
    {
        $user = $userManager->findUserByUsername($username);
        $this->accessControl($user, 'view');

        if (!$user) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/user.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route(path: '/admin/user/{username}/edit', name: 'admin_user_edit')]
    public function userEditAction($username, Request $request, UserManagerInterface $userManager,
        EntityManagerInterface $entityManager, CanonicalizerInterface $canonicalizer)
    {
        $user = $userManager->findUserByUsername($username);
        $this->accessControl($user);

        if (!$user) {
            throw $this->createNotFoundException();
        }

        // Roles that can be edited by admin
        $editableRoles = ['ROLE_ADMIN', 'ROLE_COURIER', 'ROLE_RESTAURANT', 'ROLE_STORE', 'ROLE_DISPATCHER'];

        $originalRoles = array_filter($user->getRoles(), function ($role) use ($editableRoles) {
            return in_array($role, $editableRoles);
        });

        $editForm = $this->createForm(UpdateProfileType::class, $user, [
            'with_restaurants' => true,
            'with_stores' => true,
            'with_roles' => true,
            'editable_roles' => $editableRoles
        ]);
        $editForm->handleRequest($request);

        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $user = $editForm->getData();

            $roles = $editForm->get('roles')->getData();

            $rolesToRemove = array_diff($originalRoles, $roles);

            foreach ($rolesToRemove as $role) {
                $user->removeRole($role);
            }

            foreach ($roles as $role) {
                if (!$user->hasRole($role)) {
                    $user->addRole($role);
                }
            }

            $userManager->updateUser($user);

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_user_edit', ['username' => $user->getUsername()]);
        }

        $isHrAdmin = $this->getParameter('shift_planning_enabled') && $this->isGranted('ROLE_ADMIN');
        $employeeProfileForm = null;
        $holidayRequests = [];

        if ($isHrAdmin) {
            /** @var EmployeeProfileRepository $employeeProfileRepository */
            $employeeProfileRepository = $entityManager->getRepository(EmployeeProfile::class);
            $employeeProfile = $employeeProfileRepository->findOneByUser($user);
            if (null === $employeeProfile) {
                $employeeProfile = new EmployeeProfile();
                $employeeProfile->setUser($user);
            }

            $employeeProfileForm = $this->createForm(EmployeeProfileType::class, $employeeProfile);
            $employeeProfileForm->handleRequest($request);

            if ($employeeProfileForm->isSubmitted() && $employeeProfileForm->isValid()) {
                $entityManager->persist($employeeProfile);
                $entityManager->flush();

                $this->addFlash(
                    'notice',
                    $this->translator->trans('global.changesSaved')
                );

                return $this->redirectToRoute('admin_user_edit', ['username' => $user->getUsername()]);
            }

            /** @var HolidayRequestRepository $holidayRequestRepository */
            $holidayRequestRepository = $entityManager->getRepository(\AppBundle\Entity\HolidayRequest::class);
            $holidayRequests = $holidayRequestRepository->findByUser($user);
        }

        [$mergeCandidate, $mergeCandidateOrderCount] =
            $this->findGuestCustomerToMerge($editForm, $entityManager, $canonicalizer);

        return $this->render('admin/user_edit.html.twig', [
            'form' => $editForm->createView(),
            'user' => $user,
            'is_hr_admin' => $isHrAdmin,
            'employee_profile_form' => $employeeProfileForm?->createView(),
            'holiday_requests' => $holidayRequests,
            'merge_candidate' => $mergeCandidate,
            'merge_candidate_order_count' => $mergeCandidateOrderCount,
        ]);
    }

    /**
     * The address the admin just typed belongs to a guest who ordered without
     * ever creating an account. GuestCustomerWithSameEmailExistsValidator has
     * already failed the form; this digs the guest out again so the template
     * can offer to merge them in rather than leaving a dead end.
     *
     * @return array{0: ?CustomerInterface, 1: int}
     */
    private function findGuestCustomerToMerge(
        FormInterface $editForm,
        EntityManagerInterface $entityManager,
        CanonicalizerInterface $canonicalizer): array
    {
        if (!$editForm->isSubmitted() || $editForm->isValid() || !$editForm->has('email')) {
            return [null, 0];
        }

        $found = false;
        foreach ($editForm->get('email')->getErrors() as $error) {
            $cause = $error->getCause();
            if ($cause instanceof ConstraintViolationInterface
                && $cause->getCode() === GuestCustomerWithSameEmailExists::GUEST_CUSTOMER_WITH_SAME_EMAIL_EXISTS_ERROR) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            return [null, 0];
        }

        $email = $editForm->get('email')->getData();

        if (empty($email)) {
            return [null, 0];
        }

        $customer = $entityManager->getRepository(Customer::class)->findOneBy([
            'emailCanonical' => $canonicalizer->canonicalize($email),
        ]);

        if (null === $customer || $customer->hasUser()) {
            return [null, 0];
        }

        return [$customer, $this->countRealOrders($entityManager, $customer)];
    }

    /**
     * Carts are orders too, as far as the mapping is concerned. Telling an
     * admin a guest has "4 past orders" when three of them are abandoned
     * carts would be worse than saying nothing.
     */
    private function countRealOrders(EntityManagerInterface $entityManager, CustomerInterface $customer): int
    {
        return (int) $entityManager->getRepository(Order::class)
            ->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.customer = :customer')
            ->andWhere('o.state != :cart')
            ->setParameter('customer', $customer)
            ->setParameter('cart', OrderInterface::STATE_CART)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Folds a guest's customer row into this user's, then applies the email
     * change that collided with it in the first place.
     */
    #[Route(path: '/admin/user/{username}/merge-guest-customer', name: 'admin_user_merge_guest_customer', methods: ['POST'])]
    public function userMergeGuestCustomerAction(
        $username,
        Request $request,
        UserManagerInterface $userManager,
        EntityManagerInterface $entityManager,
        CustomerMerger $customerMerger,
        CanonicalizerInterface $canonicalizer)
    {
        if (!$this->isCsrfTokenValid('admin_user_merge_guest_customer', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $user = $userManager->findUserByUsername($username);

        if (!$user) {
            throw $this->createNotFoundException();
        }

        $this->accessControl($user);

        $email = $request->request->get('email');

        if (empty($email)) {
            throw $this->createNotFoundException();
        }

        // Re-run every check the form made. The posted address is just as
        // untrusted here as it was there, and the database may have moved on
        // since the warning was rendered.
        $emailCanonical = $canonicalizer->canonicalize($email);

        $guest = $entityManager->getRepository(Customer::class)
            ->findOneBy(['emailCanonical' => $emailCanonical]);

        if (null === $guest || $guest->getId() === $user->getCustomer()->getId()) {
            throw $this->createNotFoundException();
        }

        if ($guest->hasUser() || null !== $userManager->findUserByEmail($email)) {
            $this->addFlash('error', $this->translator->trans('user.edit.email.already_used_by_account'));

            return $this->redirectToRoute('admin_user_edit', ['username' => $user->getUsername()]);
        }

        $userId = $user->getId();

        $entityManager->wrapInTransaction(function () use (
            $entityManager, $userManager, $customerMerger, $user, $guest, $email, $userId
        ) {
            // Raw SQL, and it deletes the guest row itself. That ordering is
            // load-bearing: Doctrine commits UPDATEs before DELETEs, so
            // letting a single flush do both would run the colliding email
            // UPDATE while the guest row still held the address -- the very
            // constraint violation this whole flow exists to avoid.
            $customerMerger->merge($user->getCustomer(), $guest);

            // Everything in memory is now stale: the orders we just
            // re-pointed still reference a customer row that no longer
            // exists, and $user->getCustomer() is a cached copy.
            $entityManager->clear();

            $reloaded = $entityManager->getRepository(User::class)->find($userId);

            $reloaded->setEmail($email);
            $userManager->updateUser($reloaded);
        });

        $this->addFlash('notice', $this->translator->trans('user.edit.email.merge_done'));

        return $this->redirectToRoute('admin_user_edit', ['username' => $username]);
    }

    #[Route(path: '/admin/user/{username}/delete', name: 'admin_user_delete', methods: ['POST'])]
    public function userDeleteAction($username, Request $request, UserManagerInterface $userManager)
    {
        $user = $userManager->findUserByUsername($username);
        $this->accessControl($user, 'delete');

        if (!$user) {
            throw $this->createNotFoundException();
        }

        $userManager->deleteUser($user);

        $this->addFlash(
            'notice',
            $this->translator->trans('adminDashboard.users.userHasBeenDeleted')
        );

        return $this->redirectToRoute('admin_users');
    }

    #[Route(path: '/admin/user/{username}/tracking', name: 'admin_user_tracking')]
    public function userTrackingAction($username, Request $request, UserManagerInterface $userManager)
    {
        $user = $userManager->findUserByUsername($username);

        if (!$user) {
            throw $this->createNotFoundException();
        }

        return $this->userTracking($user, 'admin');
    }

    #[Route(path: '/admin/deliveries', name: 'admin_deliveries')]
    public function deliveriesAction(Request $request,
        PaginatorInterface $paginator,
        DeliveryRepository $deliveryRepository,
        Hashids $hashids8,
        ImportRegistry $importRegistry,
        MessageBusInterface $messageBus,
        CentrifugoClient $centrifugoClient,
        SlugifyInterface $slugify,
    )
    {
        // Linked to from elsewhere — the dispatch board's Import button — to land on
        // this screen with the upload dialog already open on the right kind of file.
        // Not "import": this form is named after its own class, so a query parameter of
        // that name is read as the form's data and the page answers 400.
        $openImport = $request->query->get('upload');
        if (!in_array($openImport, [ImportQueue::TYPE_DELIVERIES, ImportQueue::TYPE_TASKS], true)) {
            $openImport = null;
        }

        $importForm = $this->createForm(ImportType::class, null, [
            'with_store' => true,
            'with_tasks' => true,
            'import_type' => $openImport ?? ImportQueue::TYPE_DELIVERIES,
            #FIXME; normally cypress e2e tests run with CSRF protection enabled, but once in a while CSRF tokens are not saved in the session (removed?) for this form
            'csrf_protection' => 'test' !== $this->environment
        ]);

        $importForm->handleRequest($request);
        if ($importForm->isSubmitted()) {
            if ($importForm->isValid()) {
                $type = ImportType::importType($importForm);

                // A delivery goes to a store, a task to a date: whichever the dispatcher
                // chose, the other field was never filled in
                $isTasks = ImportQueue::TYPE_TASKS === $type;

                return $this->handleImportUpload(
                    type: $type,
                    store: $isTasks ? null : $importForm->get('store')->getData(),
                    options: $isTasks
                        ? ['date' => $importForm->get('date')->getData()->format('Y-m-d')]
                        : [],
                    form: $importForm,
                    entityManager: $this->entityManager,
                    hashids: $hashids8,
                    filesystem: $importRegistry->handlerFor($type)->getFilesystem(),
                    slugify: $slugify,
                    routeTo: 'admin_deliveries',
                    logger: $this->logger,
                    mappingRoute: 'admin_import_mapping',
                );
            } else {
                $this->logger->warning('Import form is not valid', [
                    'errors' => $importForm->getErrors(true, false),
                ]);
            }
        }

        $dataExportForm = $this->createForm(DataExportType::class);

        $dataExportForm->handleRequest($request);
        if ($dataExportForm->isSubmitted() && $dataExportForm->isValid()) {

            $data = $dataExportForm->getData();

            $response = new Response($data['content']);

            $response->headers->add(['Content-Type' => $data['content_type']]);
            $response->headers->add([
                'Content-Disposition' => $response->headers->makeDisposition(
                    ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                    $data['filename']
                )
            ]);

            return $response;
        }

        /** @var QueryBuilder $qb */
        $qb = $deliveryRepository->createQueryBuilderWithTasks();

        $filters = [
            'query' => null,
            'range' => null,
            'owner' => false,
        ];

        $range = $this->getDeliveryDateRange($request);

        if ($request->query->get('q')) {

            $filters['query'] = $request->query->get('q');

            // Redirect startin with #
            if (str_starts_with($filters['query'], '#')) {
                $searchId = intval(trim($filters['query'], '#'));
                if (null !== $deliveryRepository->find($searchId)) {
                    return $this->redirectToRoute($this->getDeliveryRoutes()['view'], ['id' => $searchId]);
                }
            }

            $deliveryRepository->searchWithSonic($qb, $filters['query'], $request->getLocale());
            // Without this, a delivery is listed once per task (duplicates
            // across pages, inconsistent page sizes). The sections below
            // already restrict the join to the pickup task.
            $deliveryRepository->firstPickupOnly($qb);

        } elseif (null !== $range) {
            // The sections constrain t.doneBefore themselves, which would
            // contradict an explicit range ("today" + a range in the past
            // yields nothing). An explicit range wins over the section.
            $deliveryRepository->firstPickupOnly($qb);
        } else {
            if ($request->query->has('section') && method_exists($deliveryRepository, $request->query->get('section'))) {
                $qb = call_user_func([ $deliveryRepository, $request->query->get('section') ], $qb);
            } else {
                $qb = $deliveryRepository->today($qb);
            }
        }

        if (null !== $range) {
            $filters['range'] = $range;

            $deliveryRepository->dateRange($qb, $range[0], $range[1]);
        }

        // Clicking the name of a store/restaurant filters the list on it
        if (ctype_digit((string) $request->query->get('store'))) {
            $deliveryRepository->filterByStore($qb, $request->query->getInt('store'));
            $filters['owner'] = true;
        } elseif (ctype_digit((string) $request->query->get('restaurant'))) {
            $deliveryRepository->filterByRestaurant($qb, $request->query->getInt('restaurant'));
            $filters['owner'] = true;
        }

        // Stable tiebreaker, see the store delivery listing: deliveries sharing
        // the same createdAt would otherwise shuffle between pages.
        // KnpPaginator prepends its own sort, so this stays a secondary sort.
        $qb->addOrderBy('d.id', 'DESC');

        $deliveries = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            self::ITEMS_PER_PAGE,
            [
                PaginatorInterface::DEFAULT_SORT_FIELD_NAME => 'd.createdAt',
                PaginatorInterface::DEFAULT_SORT_DIRECTION => 'desc',
                PaginatorInterface::SORT_FIELD_ALLOW_LIST => ['d.createdAt'],
                // Keeps KnpPaginator from filtering, see filterByStore()
                PaginatorInterface::FILTER_FIELD_PARAMETER_NAME => '_knp_filter_field',
                PaginatorInterface::FILTER_VALUE_PARAMETER_NAME => '_knp_filter_value',
                PaginatorInterface::FILTER_FIELD_ALLOW_LIST => [],
            ]
        );

        $this->entityManager->getFilters()->enable('soft_deleteable');

        $stores = $this->entityManager->getRepository(Store::class)->findBy([], ['name' => 'ASC']);

        $this->entityManager->getFilters()->disable('soft_deleteable');

        $importDate = new \DateTime($request->query->get('date', 'now'));

        $importQueues = $this->entityManager->getRepository(ImportQueue::class)
            ->createQueryBuilder('iq')
            ->andWhere('DATE(iq.createdAt) = :import_date')
            ->orderBy('iq.createdAt', 'DESC')
            ->setParameter('import_date', $importDate->format('Y-m-d'))
            ->getQuery()
            ->getResult();

        $importIds = array_map(fn (ImportQueue $queue) => $queue->getId(), $importQueues);

        // What each import created, which says whether there is anything to cancel. A
        // failed import has saved none of them, or some.
        $importedItems = $this->entityManager->getRepository(Delivery::class)->countByImport($importIds)
            + $this->entityManager->getRepository(Task::class)->countByImport($importIds);

        return $this->render('admin/deliveries.html.twig', $this->auth([
            'deliveries' => $deliveries,
            'filters' => $filters,
            'routes' => $this->getDeliveryRoutes(),
            'stores' => $stores,
            'import_form' => $importForm->createView(),
            'open_import' => $openImport,
            'delivery_export_form' => $dataExportForm->createView(),
            'import_queues' => $importQueues,
            'imported_items' => $importedItems,
            'import_date' => $importDate,
            'centrifugo_token' => $centrifugoClient->generateConnectionToken($this->getUser()->getUserIdentifier(), (time() + 3600)),
            'centrifugo_channel' => sprintf('%s_events#%s', $this->getParameter('centrifugo_namespace'), $this->getUser()->getUserIdentifier()),
        ]));
    }

    #[Route(path: '/admin/imports/{id}/mapping', name: 'admin_import_mapping', defaults: ['layout' => 'admin.html.twig'], requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function importMappingAction(
        int $id,
        Request $request,
        ImportRegistry $importRegistry,
        ColumnDetector $columnDetector,
        ImportStatusManager $statusManager,
        MessageBusInterface $messageBus,
    )
    {
        return $this->handleImportMapping(
            id: $id,
            request: $request,
            entityManager: $this->entityManager,
            registry: $importRegistry,
            detector: $columnDetector,
            statusManager: $statusManager,
            messageBus: $messageBus,
            logger: $this->logger,
            routeTo: 'admin_deliveries',
        );
    }

    protected function getDeliveryRoutes()
    {
        return [
            'list'      => 'admin_deliveries',
            'pick'      => 'admin_delivery_pick',
            'deliver'   => 'admin_delivery_deliver',
            'view'      => 'admin_delivery',
            'store_new' => 'admin_store_delivery_new',
            'store_addresses' => 'admin_store_addresses',
            'download_images' => 'admin_store_delivery_download_images',
        ];
    }

    #[Route(path: '/admin/tasks', name: 'admin_tasks')]
    public function tasksAction(Request $request, PaginatorInterface $paginator, EntityManagerInterface $entityManager)
    {
        $form = $this->createForm(AttachToOrganizationType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $tasks = $form->get('tasks')->getData();
            $store = $form->get('store')->getData();

            if ($store) {
                foreach ($tasks as $task) {
                    if (null === $task->getOrganization()) {
                        $task->setOrganization($store->getOrganization());
                    }
                }

                $entityManager->flush();
            }

            return $this->redirectToRoute('admin_tasks');
        }

        $qb = $entityManager
            ->getRepository(Task::class)
            ->createQueryBuilder('t');

        $tasks = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            self::ITEMS_PER_PAGE,
            [
                PaginatorInterface::DEFAULT_SORT_FIELD_NAME => 't.doneBefore',
                PaginatorInterface::DEFAULT_SORT_DIRECTION => 'desc',
                PaginatorInterface::SORT_FIELD_ALLOW_LIST => ['t.doneBefore'],
                PaginatorInterface::DEFAULT_FILTER_FIELDS => [],
                PaginatorInterface::FILTER_FIELD_ALLOW_LIST => []
            ]
        );

        return $this->render('admin/tasks.html.twig', [
            'tasks' => $tasks,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/settings/taxation', name: 'admin_taxation_settings')]
    public function taxationSettingsAction(
        Request $request,
        TaxRateResolverInterface $taxRateResolver,
        TaxCategoryRepositoryInterface $taxCategoryRepository
    )
    {
        $categories = [];
        $countries = [];

        /** @var TaxCategoryInterface[] */
        $taxCategories = $taxCategoryRepository->findBy([], ['name' => 'ASC']);
        foreach ($taxCategories as $c) {

            /** @var Collection<array-key, TaxRate> */
            $rates = $c->getRates();

            $isLegacy = count($rates) === 1 && null === $rates->first()->getCountry();

            if ($isLegacy) {
                continue;
            }

            $ratesByCountry = [];
            foreach ($rates as $rate) {
                $countries[] = $rate->getCountry();
                $ratesByCountry[$rate->getCountry()][] = $rate;
            }

            $categories[] = [
                'name' => $this->translator->trans($c->getName(), [], 'taxation'),
                'rates' => $ratesByCountry,
            ];
        }

        return $this->render('admin/taxation_settings.html.twig', [
            'categories' => $categories,
            'countries' => array_unique($countries),
        ]);
    }

    #[Route(path: '/admin/tags', name: 'admin_tags')]
    public function tagsAction(Request $request, TagManager $tagManager)
    {
        if ($request->isMethod('POST') && $request->request->has('delete')) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            $id = $request->request->get('tag');
            $tag = $this->entityManager->getRepository(Tag::class)->find($id);
            $tagManager->untagAll($tag);
            $this->entityManager->remove($tag);
            $this->entityManager->flush();

            return  $this->redirectToRoute('admin_tags');
        }

        if ($request->query->has('format')) {
            if ('json' === $request->query->get('format')) {

                return new JsonResponse($tagManager->getAllTags());
            }
        }

        $tags = $this->entityManager->getRepository(Tag::class)->findBy(array(), array('name' => 'ASC'));

        return $this->render('admin/tags.html.twig', [
            'tags' => $tags
        ]);
    }

    #[Route(path: '/admin/deliveries/pricing', name: 'admin_deliveries_pricing')]
    public function pricingRuleSetsAction(Request $request, PaginatorInterface $paginator, PricingRuleSetManager $pricingRuleSetManager, ApplicationsNormalizer $normalizer, EntityManagerInterface $entityManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $qb = $entityManager->getRepository(Delivery\PricingRuleSet::class)
            ->createQueryBuilder('rs')
            ->orderBy('rs.name', 'ASC')
            ->setFirstResult(max(($request->query->getInt('page', 1) - 1), 0) * self::ITEMS_PER_PAGE / 2)
            ->setMaxResults(self::ITEMS_PER_PAGE / 2);

        $paginatedRuleSets = $paginator->paginate(
            $qb,
            max($request->query->getInt('page', 1), 1),
            self::ITEMS_PER_PAGE / 2,
            [PaginatorInterface::DISTINCT => false]
        );

        $relatedEntitiesByPricingRuleSetId = [];

        // the way we get the results for applications of pricing rule set is not very efficient (3 requests per rule set), so let's not load too much of them
        // if needed optimize (and complexifiy !) the query to get applications of the pricing rule set
        array_map(
            function ($ruleSet) use (&$relatedEntitiesByPricingRuleSetId, $normalizer, $pricingRuleSetManager) {
                $normalizedRelatedEntities = array_map(
                    function ($entity) use ($normalizer) {
                        return $normalizer->normalize(new ResourceApplication($entity));
                    },
                    $pricingRuleSetManager->getPricingRuleSetApplications($ruleSet)
                );
                $relatedEntitiesByPricingRuleSetId[$ruleSet->getId()] = $normalizedRelatedEntities;
            },
            $qb->getQuery()->getResult()
        );

        return $this->render(
            'admin/pricing_rule_sets.html.twig',
            $this->auth([
                'ruleSets' => $paginatedRuleSets,
                'relatedEntitiesByPricingRuleSetId' => $relatedEntitiesByPricingRuleSetId
            ])
        );
    }

    private function renderPricingRuleSetForm(Delivery\PricingRuleSet $ruleSet, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $originalRules = new ArrayCollection();

        foreach ($ruleSet->getRules() as $rule) {
            $originalRules->add($rule);
        }

        $packageSets = $this->entityManager->getRepository(PackageSet::class)->findAll();

        $packageNames = [];
        foreach ($packageSets as $packageSet) {
            foreach ($packageSet->getPackages() as $package) {
                $packageNames[] = $package->getName();
            }
        }

        $form = $this->createForm(PricingRuleSetType::class, $ruleSet, [
            #FIXME; normally cypress e2e tests run with CSRF protection enabled, but once in a while CSRF tokens are not saved in the session (removed?) for this form
            'csrf_protection' => 'test' !== $this->environment
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $ruleSet = $form->getData();

            foreach ($originalRules as $originalRule) {
                if (!$ruleSet->getRules()->contains($originalRule)) {
                    // When duplicating a pricing rule, entities are detached
                    if ($this->entityManager->contains($originalRule)) {
                        $this->entityManager->remove($originalRule);
                    }
                }
            }

            foreach ($ruleSet->getRules() as $rule) {
                $rule->setRuleSet($ruleSet);
            }

            if (null === $ruleSet->getId()) {
                $this->entityManager->persist($ruleSet);
            }

            $this->entityManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            $parameters = ['id' => $ruleSet->getId()];

            // Saving from the classic form should not land on the other one
            if ($this->wantsLegacyPricingForm($request)) {
                $parameters['ui'] = 'legacy';
            }

            return $this->redirectToRoute('admin_deliveries_pricing_ruleset', $parameters);
        }

        return $this->render(
            'admin/pricing_rule_set.html.twig',
            $this->auth([
                'form' => $form->createView(),
                'packages' => $packageNames,
                'ruleSetId' => $ruleSet->getId()
        ]));
    }

    #[Route(path: '/admin/deliveries/pricing/new', name: 'admin_deliveries_pricing_ruleset_new')]
    public function newPricingRuleSetAction(Request $request, PriceHelper $priceHelper)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->wantsLegacyPricingForm($request)) {
            return $this->render('admin/pricing_rule_set_beta.html.twig', $this->auth([
                'isNew' => true,
                'ruleSetId' => null,
                'taxRate' => $priceHelper->getTaxRateAmount(),
            ]));
        }

        $ruleSet = new Delivery\PricingRuleSet();

        return $this->renderPricingRuleSetForm($ruleSet, $request);
    }

    #[Route(path: '/admin/deliveries/pricing/{id}', name: 'admin_deliveries_pricing_ruleset')]
    public function pricingRuleSetAction($id, Request $request, PriceHelper $priceHelper)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $ruleSet = $this->entityManager
            ->getRepository(Delivery\PricingRuleSet::class)
            ->find($id);

        if (!$ruleSet) {
            throw $this->createNotFoundException('Pricing rule set not found');
        }

        if (!$this->wantsLegacyPricingForm($request)) {
            return $this->render('admin/pricing_rule_set_beta.html.twig', $this->auth([
                'isNew' => false,
                'ruleSetId' => $id,
                'ruleSet' => $ruleSet,
                'taxRate' => $priceHelper->getTaxRateAmount(),
            ]));
        }

        return $this->renderPricingRuleSetForm($ruleSet, $request);
    }

    #[Route(path: '/admin/deliveries/pricing/{id}/duplicate', name: 'admin_deliveries_pricing_ruleset_duplicate')]
    public function duplicatePricingRuleSetAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $ruleSet = $this->entityManager
            ->getRepository(Delivery\PricingRuleSet::class)
            ->find($id);

        if (!$ruleSet) {
            throw $this->createNotFoundException('Pricing rule set not found');
        }

        $duplicated = $ruleSet->duplicate($this->translator);

        // The copy does not go through the API processor, which is what would otherwise
        // give its rules the product option values that hold their names
        $this->pricingRuleSetManager->createProductOptionValues($duplicated);

        // The copy is saved before it is opened, rather than held in a form until
        // submitted: a grid belongs to a rule set that exists, and the form that
        // edits one loads it by id.
        $this->entityManager->persist($duplicated);
        $this->entityManager->flush();

        $this->addFlash(
            'notice',
            $this->translator->trans('global.changesSaved')
        );

        return $this->redirectToRoute(
            'admin_deliveries_pricing_ruleset',
            ['id' => $duplicated->getId()]
        );
    }

    /**
     * The form this used to serve is now the one the canonical route renders, and
     * the links people saved still work.
     */
    #[Route(path: '/admin/deliveries/pricing/beta/new', name: 'admin_deliveries_pricing_ruleset_beta_new')]
    public function newPricingRuleSetBetaAction()
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->redirectToRoute('admin_deliveries_pricing_ruleset_new');
    }

    #[Route(path: '/admin/deliveries/pricing/beta/{id}', name: 'admin_deliveries_pricing_ruleset_beta')]
    public function pricingRuleSetBetaAction($id)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->redirectToRoute('admin_deliveries_pricing_ruleset', ['id' => $id]);
    }

    /**
     * The form that was the beta is now the default. The one it replaced stays
     * reachable, for as long as it is still needed, behind ?ui=legacy.
     */
    private function wantsLegacyPricingForm(Request $request): bool
    {
        return 'legacy' === $request->query->get('ui');
    }

    private function renderFailureReasonSetForm(Delivery\FailureReasonSet $failureReasonSet, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $originalReasons = new ArrayCollection();

        foreach ($failureReasonSet->getReasons() as $reason) {
            $originalReasons->add($reason);
        }

        $form = $this->createForm(FailureReasonSetType::class, $failureReasonSet);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $failureReasonSet = $form->getData();

            foreach ($originalReasons as $originalReason) {
                if (!$failureReasonSet->getReasons()->contains($originalReason)) {
                    $this->entityManager->remove($originalReason);
                }
            }

            foreach ($failureReasonSet->getReasons() as $reason) {
                $reason->setFailureReasonSet($failureReasonSet);
            }

            if (null === $failureReasonSet->getId()) {
                $this->entityManager->persist($failureReasonSet);
            }

            $this->entityManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_deliveries_failures_failurereasonset', ['id' => $failureReasonSet->getId()]);
        }

        return $this->render('admin/failure_reason_set.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/incidents/failures', name: 'admin_failures_list')]
    public function failuresAction()
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $failureReasonSets = $this->entityManager
            ->getRepository(Delivery\FailureReasonSet::class)
            ->findBy(array(), array('name' => 'ASC'));

        return $this->render('admin/failures.html.twig', [
            'failureReasonSets' => $failureReasonSets
        ]);
    }

    #[Route(path: '/admin/incidents/failures/new', name: 'admin_deliveries_failures_failurereasonset_new')]
    public function newFailureReasonSetAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $failureReasonSet = new Delivery\FailureReasonSet();

        return $this->renderFailureReasonSetForm($failureReasonSet, $request);
    }

    #[Route(path: '/admin/incidents/failures/{id}', name: 'admin_deliveries_failures_failurereasonset')]
    public function failureReasonSetAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $failureReasonSet = $this->entityManager
            ->getRepository(Delivery\FailureReasonSet::class)
            ->find($id);

        return $this->renderFailureReasonSetForm($failureReasonSet, $request);
    }

    #[Route(path: '/admin/incidents/failures/{id}/delete', methods: ['POST'], name: 'admin_failures_delete')]
    public function deleteFailureReasonSetAction($id)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $failureReasonSet = $this->entityManager->getRepository(Delivery\FailureReasonSet::class)->find($id);

        try {
            $this->entityManager->remove($failureReasonSet);
            $this->entityManager->flush();
            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );
        } catch (ForeignKeyConstraintViolationException $_) {
            $this->addFlash(
                'error',
                $this->translator->trans('adminDashboard.failureSet.cant_delete_failure_reason_used')
            );
        }

        return $this->redirectToRoute('admin_failures_list');
    }

    #[Route(path: '/admin/zones/{id}/delete', methods: ['POST'], name: 'admin_zone_delete')]
    public function deleteZoneAction($id)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $zone = $this->entityManager->getRepository(Zone::class)->find($id);

        $this->entityManager->remove($zone);
        $this->entityManager->flush();

        return $this->redirectToRoute('admin_zones');
    }

    #[Route(path: '/admin/zones', name: 'admin_zones')]
    public function zonesAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $zoneCollection = new \stdClass();
        $zoneCollection->zones = [];

        $uploadForm = $this->createForm(GeoJSONUploadType::class);
        $zoneCollectionForm = $this->createForm(ZoneCollectionType::class, $zoneCollection);

        $zoneCollectionForm->handleRequest($request);
        if ($zoneCollectionForm->isSubmitted() && $zoneCollectionForm->isValid()) {
            $zoneCollection = $zoneCollectionForm->getData();

            foreach ($zoneCollection->zones as $zone) {
                $this->entityManager->persist($zone);
            }

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_zones');
        }

        $uploadForm->handleRequest($request);
        if ($uploadForm->isSubmitted() && $uploadForm->isValid()) {
            $geojson = $uploadForm->getData();
            foreach ($geojson as $feature) {
                $zone = new Zone();
                $zone->setGeoJSON($feature->getGeometry()->jsonSerialize());
                $zoneCollection->zones[] = $zone;
            }

            $zoneCollectionForm->setData($zoneCollection);
        }

        $zones = $this->entityManager->getRepository(Zone::class)->findAll();

        return $this->render('admin/zones.html.twig', [
            'zones' => $zones,
            'upload_form' => $uploadForm->createView(),
            'zone_collection_form' => $zoneCollectionForm->createView(),
        ]);
    }

    public function newStoreAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $store = new Store();

        return $this->renderStoreForm($store, $request, $this->translator);
    }

    #[Route(path: '/admin/restaurants/search', name: 'admin_restaurants_search')]
    public function searchRestaurantsAction(Request $request)
    {
        $query = new TypesenseQuery($request->query->get('q'), 'name');

        // Load the matching restaurants from the database rather than using the raw
        // Typesense documents: the index may still contain soft-deleted restaurants,
        // which are filtered out here (see SoftDeletedSubscriber, enabling the
        // "soft_deleteable" filter for this route).
        $results = $this->typesenseShopsFinder->query($query)->getResults();

        if ($request->query->has('format') && 'json' === $request->query->get('format')) {
            $data = array_map(function (LocalBusiness $restaurant) {
                return [
                    'id' => $restaurant->getId(),
                    'name' => $restaurant->getName(),
                ];
            }, $results);

            return new JsonResponse($data);
        }
    }

    #[Route(path: '/admin/restaurant/{restaurantId}/menus', name: 'admin_restaurant_menus')]
    public function searchRestaurantMenusAction($restaurantId)
    {
        $restaurant = $this->entityManager->getRepository(LocalBusiness::class)->find($restaurantId);

        $data = [];
        foreach($restaurant->getTaxons() as $taxon) {
            $data[] = [
                'id' => $taxon->getId(),
                'name' => $taxon->getName()
            ];
        }

        return new JsonResponse($data);
    }

    #[Route(path: '/admin/stores/search', name: 'admin_stores_search')]
    public function searchStoresAction(Request $request)
    {
        $repository = $this->entityManager->getRepository(Store::class);

        $qb = $repository->createQueryBuilder('s');
        $qb
            ->where('LOWER(s.name) LIKE :q')
            ->setParameter('q', '%' . strtolower($request->query->get('q')) . '%');

        $results = $qb->getQuery()->getResult();

        if ($request->query->has('format') && 'json' === $request->query->get('format')) {
            $data = array_map(function (Store $store) {
                return [
                    'id' => $store->getId(),
                    'name' => $store->getName(),
                    'pricingRuleSetId' => $store->getPricingRuleSet() ? $store->getPricingRuleSet()->getId() : null,
                    'address' => [
                        'addressLocality' => $store->getAddress()->getAddressLocality(),
                        'addressCountry' => $store->getAddress()->getAddressCountry(),
                        'streetAddress' => $store->getAddress()->getStreetAddress(),
                        'postalCode' => $store->getAddress()->getPostalCode(),
                        'latitude' => $store->getAddress()->getGeo()->getLatitude(),
                        'longitude' => $store->getAddress()->getGeo()->getLongitude()
                    ]
                ];
            }, $results);

            return new JsonResponse($data);
        }
    }

    #[Route(path: '/admin/users/search', name: 'admin_users_search')]
    public function searchUsersAction(Request $request)
    {
        $repository = $this->entityManager->getRepository(User::class);

        $results = $repository->search($request->query->get('q'));

        if ($request->query->has('format') && 'json' === $request->query->get('format')) {
            $data = array_map(function (User $user) {
                $text = sprintf('%s (%s)', $user->getEmail(), $user->getUsername());

                return [
                    'id' => $user->getId(),
                    'name' => $text,
                    'email' => $user->getEmail(),
                    'username' => $user->getUsername(),
                    'firstName' => $user->getGivenName(),
                    'lastName' => $user->getFamilyName(),
                ];
            }, $results);

            return new JsonResponse($data);
        }
    }

    #[Route(path: '/admin/settings', name: 'admin_settings')]
    public function settingsAction(Request $request, SettingsManager $settingsManager, Redis $redis, LoggerInterface $domainEventLogger)
    {
        /* Stripe live mode */
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $isStripeLivemode = $settingsManager->isStripeLivemode();
        $canEnableStripeLivemode = $settingsManager->canEnableStripeLivemode();
        $stripeLivemodeForm = $this->createForm(StripeLivemodeType::class);

        $stripeLivemodeForm->handleRequest($request);
        if ($stripeLivemodeForm->isSubmitted() && $stripeLivemodeForm->isValid()) {
            if ($stripeLivemodeForm->getClickedButton()) {
                if ('enable' === $stripeLivemodeForm->getClickedButton()->getName()) {
                    $settingsManager->set('stripe_livemode', 'yes');
                }
                if ('disable' === $stripeLivemodeForm->getClickedButton()->getName()) {
                    $settingsManager->set('stripe_livemode', 'no');
                }
                if ('disable_and_enable_maintenance' === $stripeLivemodeForm->getClickedButton()->getName()) {
                    $redis->set('maintenance', '1');
                    $domainEventLogger->info('Maintenance mode enabled (stripe)');

                    $settingsManager->set('stripe_livemode', 'no');
                }
                $settingsManager->flush();
            }

            return $this->redirectToRoute('admin_settings');
        }

        /* Mercadopago live mode */

        $isMercadopagoLivemode = $settingsManager->isMercadopagoLivemode();
        $canEnableMercadopagoLivemode = $settingsManager->canEnableMercadopagoLivemode();
        $mercadopagoLivemodeForm = $this->createForm(MercadopagoLivemodeType::class);

        $mercadopagoLivemodeForm->handleRequest($request);
        if ($mercadopagoLivemodeForm->isSubmitted() && $mercadopagoLivemodeForm->isValid()) {
            if ($mercadopagoLivemodeForm->getClickedButton()) {
                if ('enable' === $mercadopagoLivemodeForm->getClickedButton()->getName()) {
                    $settingsManager->set('mercadopago_livemode', 'yes');
                }
                if ('disable' === $mercadopagoLivemodeForm->getClickedButton()->getName()) {
                    $settingsManager->set('mercadopago_livemode', 'no');
                }
                if ('disable_and_enable_maintenance' === $mercadopagoLivemodeForm->getClickedButton()->getName()) {
                    $redis->set('maintenance', '1');
                    $domainEventLogger->info('Maintenance mode enabled (mercadopago)');

                    $settingsManager->set('mercadopago_livemode', 'no');
                }
                $settingsManager->flush();
            }

            return $this->redirectToRoute('admin_settings');
        }

        /* Maintenance */

        $maintenanceForm = $this->createForm(MaintenanceType::class);

        $maintenanceForm->handleRequest($request);
        if ($maintenanceForm->isSubmitted() && $maintenanceForm->isValid()) {
            if ($maintenanceForm->getClickedButton()) {
                if ('enable' === $maintenanceForm->getClickedButton()->getName()) {
                    $maintenanceMessage = $maintenanceForm->get('message')->getData();

                    $redis->set('maintenance_message', $maintenanceMessage);
                    $redis->set('maintenance', '1');
                    $domainEventLogger->info('Maintenance mode enabled');
                }
                if ('disable' === $maintenanceForm->getClickedButton()->getName()) {
                    $redis->del('maintenance_message');
                    $redis->del('maintenance');
                    $domainEventLogger->info('Maintenance mode disabled');
                }
            }

            return $this->redirectToRoute('admin_settings');
        }

        /* Banner */

        $bannerForm = $this->createForm(BannerType::class);

        $bannerForm->handleRequest($request);
        if ($bannerForm->isSubmitted() && $bannerForm->isValid()) {
            if ($bannerForm->getClickedButton()) {
                if ('enable' === $bannerForm->getClickedButton()->getName()) {
                    $bannerMessage = $bannerForm->get('message')->getData();

                    $redis->set('banner_message', $bannerMessage);
                    $redis->set('banner', '1');
                }
                if ('disable' === $bannerForm->getClickedButton()->getName()) {
                    $redis->del('banner_message');
                    $redis->del('banner');
                }
            }

            return $this->redirectToRoute('admin_settings');
        }

        /* Settings */

        $settings = $settingsManager->asEntity();
        $form = $this->createForm(SettingsType::class, $settings);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            /** @var Settings $data */
            $data = $form->getData();

            // https://github.com/phpstan/phpstan/issues/1060
            /** @phpstan-ignore foreach.nonIterable */
            foreach ($data as $name => $value) {
                $settingsManager->set($name, $value);
            }

            $settingsManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_settings');
        }

        return $this->render('admin/settings.html.twig', [
            'timezone' => $settingsManager->get('timezone'),
            'form' => $form->createView(),
            'maintenance_form' => $maintenanceForm->createView(),
            'maintenance' => $redis->get('maintenance'),
            'banner_form' => $bannerForm->createView(),
            'banner' => $redis->get('banner'),
            'stripe_livemode' => $isStripeLivemode,
            'stripe_livemode_form' => $stripeLivemodeForm->createView(),
            'can_enable_stripe_livemode' => $canEnableStripeLivemode,
            'mercadopago_livemode' => $isMercadopagoLivemode,
            'mercadopago_livemode_form' => $mercadopagoLivemodeForm->createView(),
            'can_enable_mercadopago_livemode' => $canEnableMercadopagoLivemode,
        ]);
    }

    #[Route(path: '/admin/embed', name: 'admin_embed')]
    public function embedAction()
    {
        return $this->redirectToRoute('admin_forms', [], 301);
    }

    #[Route(path: '/admin/forms/new', name: 'admin_form_new')]
    public function newFormAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $deliveryForm = new DeliveryForm();

        $form = $this->createForm(EmbedSettingsType::class, $deliveryForm);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            // Disable "Show on Home Page" on all forms ONLY if this new form is setted true
            if($deliveryForm->getShowHomepage()){
                $forms = $this->entityManager->getRepository(DeliveryForm::class)->findAll();
                foreach ($forms as $formTemp) {
                    $formTemp->setShowHomepage(false);
                }
            }

            $this->entityManager->persist($deliveryForm);
            $this->entityManager->flush();

            return $this->redirectToRoute('admin_forms');
        }

        return $this->render('admin/embed.html.twig', [
            'embed_settings_form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/forms/{id}', name: 'admin_form')]
    public function formAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $deliveryForm = $this->entityManager->getRepository(DeliveryForm::class)->find($id);

        $form = $this->createForm(EmbedSettingsType::class, $deliveryForm);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            // Disable "Show on Home Page" on all forms except current form if setted true
            if($deliveryForm->getShowHomepage()){
                $forms = $this->entityManager->getRepository(DeliveryForm::class)->findAll();
                foreach ($forms as $formTemp) {
                    if($deliveryForm->getId() != $formTemp->getId()){ //except current form
                        $formTemp->setShowHomepage(false);
                    }
                }
            }

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_forms');
        }

        return $this->render('admin/embed.html.twig', [
            'embed_settings_form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/forms', name: 'admin_forms')]
    public function formsAction()
    {
        $forms = $this->entityManager->getRepository(DeliveryForm::class)->findBy(array(), array('id' => 'ASC'));
        return $this->render('admin/forms.html.twig', $this->auth(['forms' => $forms]));
    }

    #[Route(path: '/admin/activity', name: 'admin_activity')]
    public function activityAction(Request $request, ActivityManager $activityManager)
    {
        $date = new \DateTime();
        if ($request->query->has('date')) {
            $date = new \DateTime($request->query->get('date'));
        }

        $events = $activityManager->getEventsByDate($date);

        return $this->render('admin/activity.html.twig', [
            'events' => $events,
            'date' => $date
        ]);
    }

    #[Route(path: '/admin/api/apps', name: 'admin_api_apps')]
    public function apiAppsAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if ($request->isMethod('POST') && $request->request->has('oauth2_client')) {

            $oAuth2ClientId = $request->get('oauth2_client');
            $oAuth2Client = $this->entityManager
                ->getRepository(OAuth2Client::class)
                ->find($oAuth2ClientId);

            $newSecret = hash('sha512', random_bytes(32));
            $oAuth2Client->setSecret($newSecret); /* @phpstan-ignore method.notFound */

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_api_apps');
        }

        $qb = $this->entityManager
            ->getRepository(ApiApp::class)
            ->createQueryBuilder('a');

        $apiApps = $qb->getQuery()->getResult();

        return $this->render('admin/api_apps.html.twig', [
            'api_apps' => $apiApps
        ]);
    }

    #[Route(path: '/admin/api/apps/new', name: 'admin_new_api_app')]
    public function newApiAppAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $apiApp = new ApiApp();

        $form = $this->createForm(ApiAppType::class, $apiApp);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $apiApp = $form->getData();

            $this->entityManager->persist($apiApp);
            $this->entityManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('api_apps.created.message')
            );

            return $this->redirectToRoute('admin_api_app', [ 'id' => $apiApp->getId() ]);
        }

        return $this->render('admin/api_app_form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/api/apps/{id}', name: 'admin_api_app')]
    public function apiAppAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $apiApp = $this->entityManager
            ->getRepository(ApiApp::class)
            ->find($id);

        $form = $this->createForm(ApiAppType::class, $apiApp);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $apiApp = $form->getData();

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_api_apps');
        }

        return $this->render('admin/api_app_form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/integrations', name: 'admin_integrations')]
    public function integrationsAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/integrations.html.twig');
    }

    #[Route(path: '/admin/integrations/woopit', name: 'admin_integrations_woopit')]
    public function integrationWoopitAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($request->isMethod('POST') && $request->request->has('oauth2_client')) {

            $oAuth2ClientId = $request->get('oauth2_client');
            $oAuth2Client = $this->entityManager
                ->getRepository(OAuth2Client::class)
                ->find($oAuth2ClientId);

            $newSecret = hash('sha512', random_bytes(32));
            $oAuth2Client->setSecret($newSecret); /* @phpstan-ignore method.notFound */

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_integrations');
        }

        $qb = $this->entityManager
            ->getRepository(WoopitIntegration::class)
            ->createQueryBuilder('i');

        $integrations = $qb->getQuery()->getResult();

        return $this->render('_partials/integrations/woopit/list.html.twig', [
            'integrations' => $integrations
        ]);
    }

    #[Route(path: '/admin/integrations/woopit/new', name: 'admin_new_integration_woopit')]
    public function newIntegrationAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $woopitIntegration = new WoopitIntegration();

        $form = $this->createForm(WoopitIntegrationType::class, $woopitIntegration);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $woopitIntegration = $form->getData();

            $this->entityManager->persist($woopitIntegration);
            $this->entityManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('integration.created.message')
            );

            return $this->redirectToRoute('admin_integration_woopit', [ 'id' => $woopitIntegration->getId() ]);
        }

        return $this->render('_partials/integrations/woopit/form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/integrtations/woopit/{id}', name: 'admin_integration_woopit')]
    public function integrationAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $apiApp = $this->entityManager
            ->getRepository(WoopitIntegration::class)
            ->find($id);

        $form = $this->createForm(WoopitIntegrationType::class, $apiApp);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $apiApp = $form->getData();

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_integrations_woopit');
        }

        return $this->render('_partials/integrations/woopit/form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/promotions', name: 'admin_promotions')]
    public function promotionsAction(
        Request $request,
        EntityManagerInterface $entityManager,
        PaginatorInterface $paginator)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $repository = $this->entityManager->getRepository(PromotionCouponInterface::class);

        // A coupon is "ongoing" while it has no expiry or has not expired yet,
        // "past" once it has expired. This mirrors PromotionCouponDurationEligibilityChecker
        // (expiresAt === null || now < expiresAt) so the split can be paginated in SQL.
        $now = new \DateTime();

        $ongoingQb = $repository->createQueryBuilder('c')
            ->andWhere('c.expiresAt IS NULL OR c.expiresAt > :now')
            ->andWhere('c.internal = false')
            ->setParameter('now', $now)
            ->orderBy('c.id', 'DESC');

        $pastQb = $repository->createQueryBuilder('c')
            ->andWhere('c.expiresAt IS NOT NULL AND c.expiresAt <= :now')
            ->andWhere('c.internal = false')
            ->setParameter('now', $now)
            ->orderBy('c.id', 'DESC');

        $ongoing = $paginator->paginate(
            $ongoingQb,
            $request->query->getInt('ongoing_page', 1),
            self::ITEMS_PER_PAGE,
            [PaginatorInterface::PAGE_PARAMETER_NAME => 'ongoing_page']
        );

        $past = $paginator->paginate(
            $pastQb,
            $request->query->getInt('past_page', 1),
            self::ITEMS_PER_PAGE,
            [PaginatorInterface::PAGE_PARAMETER_NAME => 'past_page']
        );

        return $this->render('admin/promotions.html.twig', [
            'ongoing' => $ongoing,
            'past' => $past,
        ]);
    }

    #[Route(path: '/admin/promotions/{id}/coupons/new', name: 'admin_new_promotion_coupon')]
    public function newPromotionCouponAction(
        $id,
        Request $request,
        PromotionRepositoryInterface $promotionRepository,
        PromotionCouponFactoryInterface $promotionCouponFactory
    )
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        /** @var PromotionInterface */
        $promotion = $promotionRepository->find($id);

        $promotionCoupon = $promotionCouponFactory->createForPromotion($promotion);

        $form = $this->createForm(PromotionCouponType::class, $promotionCoupon);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            $promotionCoupon = $form->getData();
            $promotion->addCoupon($promotionCoupon);

            $this->entityManager->flush();

            return $this->redirectToRoute('admin_promotions');
        }

        return $this->render('admin/promotion_coupon.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/promotions/credit-notes/new', name: 'admin_new_credit_note')]
    public function newCreditNoteAction(Request $request, PromotionCouponFactoryInterface $promotionCouponFactory)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $promotion = new PromotionDto();

        $order = null;
        if ($request->query->has('order')) {
            $order = $this->entityManager->getRepository(Order::class)->find($request->query->has('order'));
            /** @var CustomerInterface */
            $customer = $order->getCustomer();
            $promotion->username = $customer->getUsername();
            $promotion->restaurant = $order->getRestaurant();
        }

        $form = $this->createForm(CreditNoteType::class, $promotion);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $promotion = $data->toPromotion(
                $this->promotionFactory,
                $this->promotionRuleFactory,
                $this->promotionCouponRepository,
                $promotionCouponFactory
            );

            $this->entityManager->persist($promotion);
            $this->entityManager->flush();

            return $this->redirectToRoute('admin_promotions');
        }

        return $this->render('admin/promotion_credit_note.html.twig', $this->auth([
            'form' => $form->createView(),
            'order' => $order,
        ]));
    }

    #[Route(path: '/admin/promotions/coupons/new', name: 'admin_new_promotion_coupon_from_template')]
    public function newPromotionCouponFromTemplateAction(
        Request $request,
        PromotionRepositoryInterface $promotionRepository,
        PromotionCouponFactoryInterface $promotionCouponFactory
    )
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $template = $request->query->get('template');

        switch ($template) {
            case 'credit_note':
                return $this->newCreditNoteAction($request, $promotionCouponFactory);
            case 'free_delivery':
                $promotion = $promotionRepository->findOneByCode('FREE_DELIVERY');

                return $this->redirectToRoute('admin_new_promotion_coupon', ['id' => $promotion->getId()]);
        }

        return $this->createNotFoundException();
    }

    #[Route(path: '/admin/promotions/{id}/coupons/{code}', name: 'admin_promotion_coupon')]
    public function promotionCouponAction($id, $code, Request $request, PromotionRepositoryInterface $promotionRepository)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $promotionCoupon = $this->promotionCouponRepository->findOneByCode($code);
        $promotionRepository->find($id);

        // Minted programmatically for a specific customer (e.g. by the
        // referral program) -- not meant to be hand-edited by an admin.
        if (null !== $promotionCoupon && $promotionCoupon->isInternal()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(PromotionCouponType::class, $promotionCoupon);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            return $this->redirectToRoute('admin_promotions');
        }

        return $this->render('admin/promotion_coupon.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/orders/{id}/emails', name: 'admin_order_email_preview')]
    public function orderEmailPreviewAction($id, Request $request, EmailManager $emailManager)
    {
        $order = $this->orderRepository->find($id);

        if (!$order) {
            throw $this->createNotFoundException(sprintf('Order #%d does not exist', $id));
        }

        $method = 'createOrderCreatedMessageForCustomer';
        if ($request->query->has('method')) {
            $method = $request->query->get('method');
        }

        $message = call_user_func_array([$emailManager, $method], [$order]);

        // An email must have a "To", "Cc", or "Bcc" header."
        $message->to('dev@coopcycle.org');

        $response = new Response();
        $response->setContent((string) $message->getHtmlBody());

        return $response;
    }

    #[Route(path: '/admin/tasks/{id}/emails', name: 'admin_task_email_preview')]
    public function taskEmailPreviewAction($id, Request $request, EmailManager $emailManager)
    {
        $task = $this->entityManager->getRepository(Task::class)->find($id);

        if (!$task) {
            throw $this->createNotFoundException(sprintf('Task #%d does not exist', $id));
        }

        $method = 'createTaskCompletedMessage';
        if ($request->query->has('method')) {
            $method = $request->query->get('method');
        }
        $message = call_user_func_array([$emailManager, $method], [$task]);

        // An email must have a "To", "Cc", or "Bcc" header."
        $message->to('dev@coopcycle.org');

        $response = new Response();
        $response->setContent((string) $message->getHtmlBody());

        return $response;
    }

    #[Route(path: '/admin/emails', name: 'admin_email_preview')]
    public function emailsPreviewAction(Request $request, TwigEnvironment $twig)
    {
        $bodyRenderer = new BodyRenderer($twig);

        $message = new RegistrationMail();

        $url  = $this->generateUrl(
            'nucleos_profile_registration_confirm',
            ['token' => '123456'],
        );

        $message->setUser($this->getUser());
        $message->setConfirmationUrl($url);

        // An email must have a "To", "Cc", or "Bcc" header."
        $message->to('dev@coopcycle.org');

        $bodyRenderer->render($message);

        $response = new Response();
        $response->setContent((string) $message->getHtmlBody());

        return $response;
    }

    #[Route(path: '/admin/emails/invitation', name: 'admin_email_invitation_preview')]
    public function invitationEmailPreviewAction(Request $request, EmailManager $emailManager)
    {
        $invitation = new Invitation();
        $invitation->setUser($this->getUser());
        $invitation->setCode('123456');

        $message = $emailManager->createInvitationMessage($invitation);

        // An email must have a "To", "Cc", or "Bcc" header."
        $message->to('dev@coopcycle.org');

        $response = new Response();
        $response->setContent((string) $message->getHtmlBody());

        return $response;
    }

    #[Route(path: '/admin/restaurants/pledges', name: 'admin_restaurants_pledges')]
    public function restaurantsPledgesListAction(Request $request, EntityManagerInterface $entityManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $pledges = $entityManager->getRepository(Pledge::class)->findAll();

        if ($request->isMethod('POST')) {
            $id = $request->request->get('pledge');
            $pledge = $entityManager->getRepository(Pledge::class)->find($id);
            if ($request->request->has('accept')) {
                $restaurant = $pledge->accept();
                $entityManager->persist($restaurant);
                $entityManager->flush();

                return $this->redirectToRoute('admin_restaurant', [
                    'id' => $restaurant->getId()
                ]);
            }
            if ($request->request->has('reject')) {
                $pledge->setState('refused');
                $entityManager->flush();
                return $this->redirectToRoute('admin_restaurants_pledges');
            }
        }

        return $this->render('admin/restaurant_pledges.html.twig', [
            'pledges' => $pledges,
        ]);
    }

    #[Route(path: '/admin/restaurants/pledges/{id}/emails', name: 'admin_pledge_email_preview')]
    public function pledgeEmailPreviewAction($id, Request $request, EmailManager $emailManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $pledge = $this->entityManager->getRepository(Pledge::class)->find($id);

        if (!$pledge) {
            throw $this->createNotFoundException(sprintf('Pledge #%d does not exist', $id));
        }

        $method = 'createAdminPledgeConfirmationMessage';
        if ($request->query->has('method')) {
            $method = $request->query->get('method');
        }
        $message = call_user_func_array([$emailManager, $method], [$pledge]);

        $response = new Response();
        $response->setContent($message->getBody());

        return $response;
    }

    #[Route(path: '/admin/settings/time-slots', name: 'admin_time_slots')]
    public function timeSlotsAction(Request $request, PaginatorInterface $paginator, ApplicationsNormalizer $normalizer, TimeSlotManager $timeSlotManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $qb = $this->entityManager->getRepository(TimeSlot::class)
            ->createQueryBuilder('rs')
            ->orderBy('rs.name', 'ASC')
            ->setFirstResult(max(($request->query->getInt('page', 1) - 1), 0) * self::ITEMS_PER_PAGE / 2)
            ->setMaxResults(self::ITEMS_PER_PAGE / 2);

        $paginatedTimeSlots = $paginator->paginate(
            $qb,
            max($request->query->getInt('page', 1), 1),
            self::ITEMS_PER_PAGE / 2,
            [PaginatorInterface::DISTINCT => false]
        );

        $relatedEntitiesByTimeSlotId = [];

        // if needed optimize (and complexifiy !) the query to get applications of the time slot
        array_map(
            function ($ruleSet) use (&$relatedEntitiesByTimeSlotId, $normalizer, $timeSlotManager) {
                $normalizedRelatedEntities = array_map(
                    function ($entity) use ($normalizer) {
                        return $normalizer->normalize(new ResourceApplication($entity));
                    },
                    $timeSlotManager->getTimeSlotApplications($ruleSet)
                );
                $relatedEntitiesByTimeSlotId[$ruleSet->getId()] = $normalizedRelatedEntities;
            },
            $qb->getQuery()->getResult()
        );

        return $this->render('admin/time_slots.html.twig', $this->auth([
            'time_slots' => $paginatedTimeSlots,
            'relatedEntitiesByTimeSlotId' => $relatedEntitiesByTimeSlotId
        ]));
    }

    private function renderTimeSlotForm(Request $request, TimeSlot $timeSlot, EntityManagerInterface $objectManager)
    {
        $form = $this->createForm(TimeSlotType::class, $timeSlot, [
            'validation_groups' => ['last_mile']
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            $objectManager->persist($timeSlot);
            $objectManager->flush();

            return $this->redirectToRoute('admin_time_slots');
        }

        return $this->render('admin/time_slot.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/admin/settings/time-slots/new', name: 'admin_new_time_slot')]
    public function newTimeSlotAction(Request $request, EntityManagerInterface $objectManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $timeSlot = new TimeSlot();

        return $this->renderTimeSlotForm($request, $timeSlot, $objectManager);
    }

    #[Route(path: '/admin/settings/time-slots/preview', name: 'admin_time_slot_preview')]
    public function timeSlotPreviewAction(Request $request, EntityManagerInterface $objectManager)
    {
        $timeSlot = new TimeSlot();

        $form = $this->createForm(TimeSlotType::class, $timeSlot);

        $form->handleRequest($request);

        if ($form->isSubmitted()) {

            $timeSlot = $form->getData();

            $form = $this->createFormBuilder()
                ->add('example', TimeSlotChoiceType::class, [
                    'time_slot' => $timeSlot,
                ])
                ->getForm();

            return $this->render('admin/time_slot_preview.html.twig', [
                'form' => $form->createView(),
            ]);
        }

        return new Response('', 200);
    }

    #[Route(path: '/admin/settings/time-slots/{id}', name: 'admin_time_slot')]
    public function timeSlotAction($id, Request $request, EntityManagerInterface $objectManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $timeSlot = $this->entityManager->getRepository(TimeSlot::class)->find($id);

        if (!$timeSlot) {
            throw $this->createNotFoundException(sprintf('Time slot #%d does not exist', $id));
        }

        return $this->renderTimeSlotForm($request, $timeSlot, $objectManager);
    }

    #[Route(path: '/admin/settings/packages', name: 'admin_packages')]
    public function packageSetsAction(Request $request, PaginatorInterface $paginator, PackageSetManager $packageSetManager, ApplicationsNormalizer $normalizer)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $qb = $this->entityManager->getRepository(PackageSet::class)
            ->createQueryBuilder('ps')
            ->orderBy('ps.name', 'ASC')
            ->setFirstResult(($request->query->getInt('page', 1) - 1) * self::ITEMS_PER_PAGE / 2)
            ->setMaxResults(self::ITEMS_PER_PAGE / 2);

            $packageSets = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            self::ITEMS_PER_PAGE / 2,
            [PaginatorInterface::DISTINCT => false,]
        );

        $relatedEntitiesByPackageSetId = [];
        // the way we get the results for applications of package set is not very efficient (3 requests per rule set), so let's not load too much of them
        // if needed optimize (and complexifiy !) the query to get applications of the package set
        array_map(
            function ($packageSet) use (&$relatedEntitiesByPackageSetId, $normalizer, $packageSetManager) {
                $normalizedRelatedEntities = array_map(
                    function ($entity) use ($normalizer) {
                        return $normalizer->normalize(new ResourceApplication($entity));
                    },
                    $packageSetManager->getPackageSetApplications($packageSet)
                );
                $relatedEntitiesByPackageSetId[$packageSet->getId()] = $normalizedRelatedEntities;
            },
            $qb->getQuery()->getResult()
        );

        return $this->render(
            'admin/package_sets.html.twig',
            $this->auth(['package_sets' => $packageSets, 'relatedEntitiesByPackageSetId' => $relatedEntitiesByPackageSetId])
        );
    }

    private function renderPackageSetForm(Request $request, PackageSet $packageSet, EntityManagerInterface $objectManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $form = $this->createForm(PackageSetType::class, $packageSet);

        $originalPackages = new ArrayCollection();

        foreach ($packageSet->getPackages() as $package) {
            $originalPackages->add($package);
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            $packageSet = $form->getData();

            foreach ($originalPackages as $originalPackage) {
                if (!$packageSet->getPackages()->contains($originalPackage)) {
                    $objectManager->remove($originalPackage);
                    // $originalPackage->setPackageSet(null);
                }
            }

            $objectManager->persist($packageSet);
            $objectManager->flush();

            return $this->redirectToRoute('admin_packages');
        }

        return $this->render('admin/package_set.html.twig', $this->auth(['form' => $form->createView()]));
    }

    #[Route(path: '/admin/settings/packages/new', name: 'admin_new_package')]
    public function newPackageSetAction(Request $request, EntityManagerInterface $objectManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $packageSet = new PackageSet();

        return $this->renderPackageSetForm($request, $packageSet, $objectManager);
    }

    #[Route(path: '/admin/settings/packages/{id}', name: 'admin_package')]
    public function packageSetAction($id, Request $request, EntityManagerInterface $objectManager)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $packageSet = $this->entityManager->getRepository(PackageSet::class)->find($id);


        if (!$packageSet) {
            throw $this->createNotFoundException(sprintf('Package set #%d does not exist', $id));
        }

        return $this->renderPackageSetForm($request, $packageSet, $objectManager);
    }

    public function taskReceiptAction($id, TwigEnvironment $twig)
    {
        $task = $this->entityManager->getRepository(Task::class)->find($id);

        $html = $twig->render('task/receipt.pdf.twig', [
            'task' => $task,
        ]);

        $pdf = $this->browserlessClient->request('POST', '/pdf', [
            'json' => ['html' => $html]
        ]);

        $response = new Response($pdf->getContent());

        $response->headers->add(['Content-Type' => 'application/pdf']);
        $response->headers->add([
            'Content-Disposition' => $response->headers->makeDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                sprintf('task-%d-receipt.pdf', $task->getId())
            )
        ]);

        return $response;
    }

    public function customizeAction(Request $request)
    {
        $isDemo = $this->getParameter('is_demo');

        if ($isDemo) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(CustomizeType::class);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_customize');
        }

        return $this->render('admin/customize.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    public function customizeHomepageAction(TranslatorInterface $translator, Request $request)
    {
        $isDemo = $this->getParameter('is_demo');

        if ($isDemo) {
            throw $this->createNotFoundException();
        }

        $blocks = $this->entityManager->getRepository(HomepageBlock::class)->findAll();

        $cuisines = $this->entityManager->getRepository(LocalBusiness::class)->findCuisinesByFilters();
        $shopTypes = array_map(fn ($t) => LocalBusiness::getKeyForType($t), array_keys($this->entityManager->getRepository(LocalBusiness::class)->countByType()));

        $deliveryForms = $this->entityManager->getRepository(DeliveryForm::class)->findAll();

        $shopCollections = $this->entityManager->getRepository(ShopCollection::class)->findAll();

        return $this->render('admin/customize_homepage.html.twig', $this->auth([
            'blocks' => $blocks,
            'cuisines' => array_map(function ($c) use ($translator) {
                return [
                    'label' => $translator->trans($c->getName(), [], 'cuisines'),
                    'value' => $c->getName(),
                ];
            }, $cuisines),
            'shop_types' => $shopTypes,
            'delivery_forms' => $deliveryForms,
            'shop_collections' => $shopCollections,
            'edenred_enabled' => $this->getParameter('edenred_enabled'),
        ]));
    }

    public function customizeEmailsAction(Request $request, EmailTemplateManager $emailTemplateManager)
    {
        $isDemo = $this->getParameter('is_demo');

        if ($isDemo) {
            throw $this->createNotFoundException();
        }

        $supportedLocales = $emailTemplateManager->getSupportedLocales();

        // Put the platform's primary locale first so it's the default tab
        $platformLocale = $this->platformLocale;
        if (isset($supportedLocales[$platformLocale])) {
            $supportedLocales = [$platformLocale => $supportedLocales[$platformLocale]]
                + $supportedLocales;
        }

        // Build email type metadata for every supported locale so the JS knows
        // which locale×type combinations already have a custom template.
        $emailTypes = [];
        foreach ($supportedLocales as $locale => $localeLabel) {
            foreach ($emailTemplateManager->getEmailTypes($locale) as $type => $meta) {
                $emailTypes[$type]['label_by_locale'][$locale] = $meta['label'];
                $emailTypes[$type]['variables']                = $meta['variables'];
                $emailTypes[$type]['slots']                    = $meta['slots'];
                $emailTypes[$type]['folder']                   = $meta['folder'];
                $emailTypes[$type]['is_custom_by_locale'][$locale] =
                    $emailTemplateManager->getCustomTemplate($type, $locale) !== null;
            }
        }

        $layoutIsCustomByLocale = [];
        foreach ($supportedLocales as $locale => $localeLabel) {
            $layoutIsCustomByLocale[$locale] = $emailTemplateManager->getCustomLayout($locale) !== null;
        }

        return $this->render('admin/customize_emails.html.twig', $this->auth([
            'email_types'                => $emailTypes,
            'supported_locales'          => $supportedLocales,
            'layout_is_custom_by_locale' => $layoutIsCustomByLocale,
            'theme_palette'              => $emailTemplateManager->getThemePalette(),
        ]));
    }

    /**
     * GET/POST/DELETE /admin/customize/emails/layout
     *
     * Manages the shared layout template that wraps all per-type fragments.
     */
    public function emailLayoutAction(Request $request, EmailTemplateManager $emailTemplateManager): JsonResponse
    {
        $isDemo = $this->getParameter('is_demo');

        if ($isDemo) {
            return $this->json(['error' => 'Not available in demo'], 403);
        }

        $locale = $request->query->get('locale', 'en');
        if (!$emailTemplateManager->isValidLocale($locale)) {
            $locale = 'en';
        }

        if ($request->isMethod('POST')) {
            $data = json_decode($request->getContent(), true);
            $mjml = trim($data['mjml'] ?? '');

            if (empty($mjml)) {
                return $this->json(['error' => 'Empty template'], 400);
            }

            $emailTemplateManager->saveLayout($locale, $mjml);

            return $this->json(['success' => true, 'is_custom' => true]);
        }

        if ($request->isMethod('DELETE')) {
            $emailTemplateManager->deleteLayout($locale);

            return $this->json([
                'success'   => true,
                'is_custom' => false,
                'mjml'      => $emailTemplateManager->getDefaultLayout(),
            ]);
        }

        // GET: return the layout MJML (custom or default)
        $custom = $emailTemplateManager->getCustomLayout($locale);
        $mjml = $custom ?? $emailTemplateManager->getDefaultLayout();

        return $this->json([
            'mjml'      => $emailTemplateManager->forEditor($mjml),
            'is_custom' => $custom !== null,
        ]);
    }

    /**
     * GET/POST/DELETE /admin/customize/emails/{type}
     *
     * Manages per-email-type fragments (inner mj-section blocks only, no wrapper).
     * GET returns a GrapeJS-ready shell (fragment wrapped in layout head + body).
     * POST stores the raw fragment sent by the JS (body children only).
     */
    public function emailTemplateAction(string $type, Request $request, EmailTemplateManager $emailTemplateManager): JsonResponse
    {
        $isDemo = $this->getParameter('is_demo');

        if ($isDemo) {
            return $this->json(['error' => 'Not available in demo'], 403);
        }

        if (!$emailTemplateManager->isValidType($type)) {
            return $this->json(['error' => 'Unknown email type'], 404);
        }

        $locale = $request->query->get('locale', 'en');
        if (!$emailTemplateManager->isValidLocale($locale)) {
            $locale = 'en';
        }

        if ($request->isMethod('POST')) {
            $data = json_decode($request->getContent(), true);
            $mjml = trim($data['mjml'] ?? '');

            if (empty($mjml)) {
                return $this->json(['error' => 'Empty template'], 400);
            }

            // Normalise: if the editor sent a full MJML document (e.g. legacy),
            // extract only the body content so we always store a pure fragment.
            $emailTemplateManager->saveTemplate($type, $emailTemplateManager->ensureFragment($mjml), $locale);

            return $this->json(['success' => true]);
        }

        if ($request->isMethod('DELETE')) {
            $emailTemplateManager->deleteTemplate($type, $locale);

            ['mjml' => $mjml, 'is_custom' => $isCustom] = $emailTemplateManager->buildEditorMjml($type, $locale);
            return $this->json(['success' => true, 'is_custom' => false, 'mjml' => $mjml]);
        }

        // GET: return the full stitched MJML (layout + fragment) for GrapeJS
        ['mjml' => $mjml, 'is_custom' => $isCustom] = $emailTemplateManager->buildEditorMjml($type, $locale);

        return $this->json(['mjml' => $mjml, 'is_custom' => $isCustom]);
    }

    /**
     * POST /admin/customize/emails/{type}/send-test
     *
     * Renders the given email type with synthetic placeholder data and sends it
     * to the address supplied in the request body {"email": "..."}.
     */
    public function emailSendTestAction(
        string $type,
        Request $request,
        EmailTemplateManager $emailTemplateManager,
        RendererInterface $mjml,
        EmailManager $emailManager,
        MailerInterface $mailer
    ): JsonResponse {
        if ($this->getParameter('is_demo')) {
            return $this->json(['error' => 'Not available in demo'], 403);
        }

        if (!$emailTemplateManager->isValidType($type)) {
            return $this->json(['error' => 'Unknown email type'], 404);
        }

        $locale = $request->query->get('locale', 'en');
        if (!$emailTemplateManager->isValidLocale($locale)) {
            $locale = 'en';
        }

        $data  = json_decode($request->getContent(), true);
        $email = trim($data['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['error' => 'Invalid email address'], 400);
        }

        try {
            $mjmlContent = $emailTemplateManager->renderTestTemplate($type, $locale);
            $html        = $mjml->render($mjmlContent);
            $label       = $emailTemplateManager->getEmailTypes($locale)[$type]['label'] ?? $type;
            $message     = $emailManager->createHtmlMessage(sprintf('[Test] %s', $label), $html);
            $message->to($email);
            $mailer->send($message);

            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], 500);
        }
    }

    private function handleHubForm(Hub $hub, Request $request)
    {
        $form = $this->createForm(HubType::class, $hub);

        if ($request->isMethod('POST') && $form->handleRequest($request)->isValid()) {
            $this->entityManager->persist($hub);
            $this->entityManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_hub', ['id' => $hub->getId()]);
        }

        return $this->render('admin/hub.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    private function handleBusinessRestaurantGroupForm(BusinessRestaurantGroup $businessRestaurantGroup, Request $request)
    {
        $originalRestaurantsWithMenu = new ArrayCollection();

        foreach($businessRestaurantGroup->getRestaurantsWithMenu() as $restaurantMenu) {
            $originalRestaurantsWithMenu->add($restaurantMenu);
        }

        $form = $this->createForm(BusinessRestaurantGroupType::class, $businessRestaurantGroup);

        if ($request->isMethod('POST') && $form->handleRequest($request)->isValid()) {
            foreach ($originalRestaurantsWithMenu as $restaurantMenu) {
                if (false === $businessRestaurantGroup->getRestaurantsWithMenu()->contains($restaurantMenu)) {
                    $businessRestaurantGroup->removeRestaurantWithMenu($restaurantMenu);
                    $this->entityManager->remove($restaurantMenu);
                }
            }

            $this->entityManager->persist($businessRestaurantGroup);
            $this->entityManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_business_restaurant_group', ['id' => $businessRestaurantGroup->getId()]);
        }

        return $this->render('admin/business_restaurant_group.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    public function newHubAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $hub = new Hub();

        return $this->handleHubForm($hub, $request);
    }

    public function newBusinessRestaurantGroupAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $businessRestaurantGroup = new BusinessRestaurantGroup();

        return $this->handleBusinessRestaurantGroupForm($businessRestaurantGroup, $request);
    }

    public function hubAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $hub = $this->entityManager->getRepository(Hub::class)->find($id);

        if (!$hub) {
            throw $this->createNotFoundException(sprintf('Hub #%d does not exist', $id));
        }

        return $this->handleHubForm($hub, $request);
    }

    public function businessRestaurantGroupAction($id, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $businessRestaurantGroup = $this->entityManager->getRepository(BusinessRestaurantGroup::class)->find($id);

        if (!$businessRestaurantGroup) {
            throw $this->createNotFoundException(sprintf('Restaurants For Business #%d does not exist', $id));
        }

        return $this->handleBusinessRestaurantGroupForm($businessRestaurantGroup, $request);
    }

    public function businessRestaurantGroupListAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $businessRestaurantGroupList = $this->entityManager->getRepository(BusinessRestaurantGroup::class)->findAll();

        return $this->render('admin/business_restaurant_group_list.html.twig', [
            'business_restaurant_group_list' => $businessRestaurantGroupList,
        ]);
    }

    public function hubsAction(Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $hubs = $this->entityManager->getRepository(Hub::class)->findAll();

        return $this->render('admin/hubs.html.twig', [
            'hubs' => $hubs,
        ]);
    }

    public function businessAccountsAction()
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $accounts = $this->entityManager->getRepository(BusinessAccount::class)->findBy(array(), array('name' => 'ASC'));

        return $this->render('admin/business_accounts.html.twig', [
            'accounts' => $accounts,
        ]);
    }

    public function newBusinessAccountAction(
        Request $request,
        CanonicalizerInterface $canonicalizer,
        EmailManager $emailManager,
        TokenGeneratorInterface $tokenGenerator,
        EntityManagerInterface $objectManager,
        PaginatorInterface $paginator)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $account = new BusinessAccount();

        return $this->handleBusinessAccountForm($account, $request, $canonicalizer, $emailManager, $tokenGenerator, $objectManager, $paginator);
    }

    public function businessAccountResendRegistrationEmailAction(
        Request $request, EmailManager $emailManager, EntityManagerInterface $objectManager)
    {
        if ($request->request->has('invitationId')) {
            $invitationId = $request->request->get('invitationId');

            $businessAccountInvitation = $objectManager->getRepository(BusinessAccountInvitation::class)->find($invitationId);
            $businessAccount = $businessAccountInvitation->getBusinessAccount();
            $invitation = $businessAccountInvitation->getInvitation();

            $message = $emailManager->createBusinessAccountInvitationMessage($invitation, $businessAccount);
            $emailManager->sendTo($message, $invitation->getEmail());
            $invitation->setSentAt(new \DateTime());

            $objectManager->persist($invitation);
            $objectManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('form.business_acount.resend_invitation.confirm')
            );

            return $this->redirectToRoute('admin_business_account', ['id' => $businessAccount->getId()]);
        }

        $this->addFlash(
            'notice',
            $this->translator->trans('form.business_acount.resend_invitation.failed')
        );

        return $this->redirectToRoute('admin_business_accounts');
    }

    private function handleBusinessAccountForm(
        BusinessAccount $businessAccount,
        Request $request,
        CanonicalizerInterface $canonicalizer,
        EmailManager $emailManager,
        TokenGeneratorInterface $tokenGenerator,
        EntityManagerInterface $objectManager,
        PaginatorInterface $paginator)
    {
        $form = $this->createForm(BusinessAccountType::class, $businessAccount, [
            #FIXME; normally cypress e2e tests run with CSRF protection enabled, but once in a while CSRF tokens are not saved in the session (removed?) for this form
            'csrf_protection' => 'test' !== $this->environment
        ]);

        if ($request->isMethod('POST')) {
            if ($form->handleRequest($request)->isValid()) {
                if (null === $businessAccount->getId()) {
                    $managerEmail = $form->get('managerEmail')->getData();

                    $invitation = new Invitation();
                    $invitation->setEmail($canonicalizer->canonicalize($managerEmail));
                    $invitation->setUser($this->getUser());
                    $invitation->setCode($tokenGenerator->generateToken());
                    $invitation->addRole('ROLE_BUSINESS_ACCOUNT');

                    // Send invitation email
                    $message = $emailManager->createBusinessAccountInvitationMessage($invitation, $businessAccount);
                    $emailManager->sendTo($message, $invitation->getEmail());
                    $invitation->setSentAt(new \DateTime());

                    $businessAccountInvitation = new BusinessAccountInvitation();
                    $businessAccountInvitation->setBusinessAccount($businessAccount);
                    $businessAccountInvitation->setInvitation($invitation);

                    $objectManager->persist($businessAccountInvitation);

                    $this->addFlash(
                        'notice',
                        $this->translator->trans('form.business_acount.send_invitation.confirm')
                    );
                } else {
                    $this->addFlash(
                        'notice',
                        $this->translator->trans('global.changesSaved')
                    );
                }

                $objectManager->persist($businessAccount);
                $objectManager->flush();

                return $this->redirectToRoute('admin_business_accounts');
            } else {
                $this->logger->warning('handleBusinessAccountForm; form is not valid', [
                    'errors' => $form->getErrors(true, false),
                ]);
            }
        }

        $orders = [];

        if (null !== $businessAccount->getId()) {
            $qb = $objectManager->getRepository(Order::class)->createQueryBuilder('o');
            $qb
                ->andWhere('o.businessAccount = :business_account')
                ->setParameter('business_account', $businessAccount);

            $orders = $paginator->paginate(
                $qb,
                $request->query->getInt('page', 1),
                self::ITEMS_PER_PAGE,
                [
                    PaginatorInterface::DEFAULT_SORT_FIELD_NAME => 'o.createdAt',
                    PaginatorInterface::DEFAULT_SORT_DIRECTION => 'desc',
                    PaginatorInterface::SORT_FIELD_ALLOW_LIST => ['o.createdAt'],
                ]
            );
        }

        return $this->render('admin/business_account.html.twig', [
            'form' => $form->createView(),
            'orders' => $orders,
        ]);
    }

    public function businessAccountAction(
        $id,
        Request $request,
        CanonicalizerInterface $canonicalizer,
        EmailManager $emailManager,
        TokenGeneratorInterface $tokenGenerator,
        EntityManagerInterface $objectManager,
        PaginatorInterface $paginator)
    {
        if ($this->isGranted('ROLE_BUSINESS_ACCOUNT')) {
            $businessAccount = $this->getUser()->getBusinessAccount();
        } else {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
            $businessAccount = $this->entityManager->getRepository(BusinessAccount::class)->find($id);
        }

        if (!$businessAccount) {
            throw $this->createNotFoundException(sprintf('Business account #%d does not exist', $id));
        }

        return $this->handleBusinessAccountForm($businessAccount, $request, $canonicalizer, $emailManager, $tokenGenerator, $objectManager, $paginator);
    }


    #[HideSoftDeleted]
    public function restaurantListAction(Request $request, SettingsManager $settingsManager, PaginatorInterface $paginator)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $routes = $request->attributes->get('routes');

        $pledgeCount = $this->entityManager
            ->getRepository(Pledge::class)
            ->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.state = :state_new')
            ->setParameter('state_new', 'new')
            ->getQuery()
            ->getSingleScalarResult()
            ;

        $pledgesEnabled = filter_var(
            $settingsManager->get('enable_restaurant_pledges'),
            FILTER_VALIDATE_BOOLEAN
        );

        $pledgeForm = $this->createFormBuilder([
            'enable_restaurant_pledges' => $pledgesEnabled,
        ])
        ->add('enable_restaurant_pledges', CheckboxType::class, [
            'label' => 'form.settings.enable_restaurant_pledges.label',
            'required' => false,
        ])
        ->getForm();

        $pledgeForm->handleRequest($request);

        if ($pledgeForm->isSubmitted() && $pledgeForm->isValid()) {

            $enabled = $pledgeForm->get('enable_restaurant_pledges')->getData();

            $settingsManager->set('enable_restaurant_pledges', $enabled ? 'yes' : 'no');
            $settingsManager->flush();

            $this->addFlash(
                'notice',
                $this->translator->trans('global.changesSaved')
            );

            return $this->redirectToRoute('admin_restaurants');
        }

        $qb = $this->entityManager->getRepository(LocalBusiness::class)->createQueryBuilder('r');
        $qb
            ->addOrderBy('r.enabled', 'DESC')
            ->addOrderBy('r.name', 'ASC');

        $restaurants = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            self::ITEMS_PER_PAGE
        );

        return $this->render($request->attributes->get('template'), $this->auth([
            'layout' => $request->attributes->get('layout'),
            'restaurants' => $restaurants,
            'dashboard_route' => $routes['dashboard'],
            'menu_taxon_route' => $routes['menu_taxon'],
            'menu_taxons_route' => $routes['menu_taxons'],
            'restaurant_route' => $routes['restaurant'],
            'products_route' => $routes['products'],
            'pledge_count' => $pledgeCount,
            'pledge_form' => $pledgeForm->createView(),
        ]));
    }


    public function metricsAction(
        LocalBusinessRepository $localBusinessRepository,
        CubeJsTokenFactory $tokenFactory,
        TagManager $tagManager,
        Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $zeroWasteCount = $localBusinessRepository->countZeroWaste();

        return $this->render('admin/metrics.html.twig', [
            'cube_token' => $tokenFactory->createToken(),
            'zero_waste' => $zeroWasteCount > 0,
            'tags' => $tagManager->getAllTags(),
        ]);
    }

    #[Route(path: '/admin/vehicles', name: 'admin_vehicles')]
    public function vehiclesAction()
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/vehicles.html.twig', $this->auth([]));
    }

    #[Route(path: '/admin/warehouses', name: 'admin_warehouses')]
    public function warehousesAction()
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/warehouses.html.twig', $this->auth([]));
    }

    #[Route(path: '/admin/invoicing', name: 'admin_invoicing')]
    public function invoicingAction()
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/invoicing.html.twig', $this->auth([]));
    }

    #[Route(path: '/admin/shifts', name: 'admin_shift_planning')]
    public function shiftPlanningAction(CubeJsTokenFactory $tokenFactory)
    {
        if (!$this->getParameter('shift_planning_enabled')) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/shift_planning.html.twig', $this->auth([
            // For the Reports tab, which reads ClickHouse through Cube.js
            'cube_token' => $tokenFactory->createToken(),
        ]));
    }

    #[Route(path: '/admin/shop-collections/preview/{component}', name: 'admin_shop_collection_preview')]
    public function shopCollectionPreviewAction($component,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
        Request $request)
    {
        $componentNames = ['zerowaste' => 'ZeroWaste'];
        $componentName = $componentNames[$component] ?? ucfirst($component);

        return $this->render('admin/shop_collection_preview.html.twig', [
            'component' => 'ShopCollection:'.$componentName,
            'props' => $request->query->all(),
        ]);
    }

    public function customizeShopCollectionsAction(EntityManagerInterface $entityManager)
    {
        $collections = $entityManager->getRepository(ShopCollection::class)->findAll();
        $shops = $entityManager->getRepository(LocalBusiness::class)->findAll();

        return $this->render('admin/customize_shop_collection.html.twig', $this->auth([
            'collections' => $collections,
            'shops' => $shops,
        ]));
    }

    #[Route(path: '/admin/cuisine-icons', name: 'admin_cuisine_icons')]
    public function cuisineIconsAction(EntityManagerInterface $entityManager)
    {
        $cuisines = $entityManager->getRepository(Cuisine::class)->findAll();

        return $this->render('admin/cuisine_icons.html.twig', [
            'cuisines' => $cuisines,
        ]);
    }
}
