<?php

namespace Tests\Behat;

use ACSEO\TypesenseBundle\Manager\CollectionManager;
use ApiPlatform\Api\IriConverterInterface;
use AppBundle\DataType\TsRange;
use AppBundle\Doctrine\EventSubscriber\MockDateSubscriber;
use AppBundle\Entity\ApiApp;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\ClosingRule;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Address;
use AppBundle\Entity\Delivery\FailureReasonSet;
use AppBundle\Entity\Organization;
use AppBundle\Entity\RemotePushToken;
use AppBundle\Entity\ReusablePackaging;
use AppBundle\Entity\ReusablePackagings;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\Store;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Sylius\OrderRepository;
use AppBundle\Entity\Task;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Shopify\ShopifyOrder;
use AppBundle\Entity\Shopify\ShopifyShop;
use AppBundle\Entity\Subcontracting\AcceptanceRule;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Urbantz\Hub as UrbantzHub;
use AppBundle\Fixtures\DatabasePurger;
use AppBundle\Service\SettingsManager;
use AppBundle\Service\Shift\CalendarFeed;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Sylius\Order\OrderNumberAssigner;
use AppBundle\Entity\Sylius\Product;
use AppBundle\Entity\User;
use AppBundle\Entity\Zone;
use AppBundle\Service\OrderManager;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use AppBundle\Utils\Barcode\BarcodeUtils;
use AppBundle\Utils\OrderTimelineCalculator;
use Behat\Behat\Context\Context;
use Behat\Behat\Context\SnippetAcceptingContext;
use Behat\Behat\Hook\Scope\AfterStepScope;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Hook\AfterScenario;
use Behat\Hook\AfterStep;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Behat\Testwork\Tester\Result\TestResult;
use Behat\Testwork\Tester\Result\ExceptionResult;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Faker\Generator as FakerGenerator;
use Fidry\AliceDataFixtures\Persistence\PurgeMode;
use Nucleos\UserBundle\Model\UserManager;
use Nucleos\UserBundle\Util\UserManipulator;
use PHPUnit\Framework\Assert;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Redis;
use Stripe\Stripe;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Carbon\Carbon;
use libphonenumber\PhoneNumberUtil;
use Fidry\AliceDataFixtures\LoaderInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client as OAuthClient;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use League\Bundle\OAuth2ServerBundle\OAuth2Grants;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use League\OAuth2\Server\AuthorizationServer;
use GeoJson\GeoJson;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Sylius\Component\Order\Processor\OrderProcessorInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Gesdinet\JWTRefreshTokenBundle\Entity\RefreshToken;
use Tests\Integration\Zelty\TestZeltyTaxesMapper;
use Typesense\Exceptions\ObjectNotFound;

/**
 * Defines application features from the specific context.
 */
class FeatureContext implements Context, SnippetAcceptingContext
{
    private $restContext;

    private $minkContext;

    private $tokens;

    private $oAuthTokens;

    private $apiKeys;

    private ?string $rememberedIri = null;

    /**
     * Initializes context.
     *
     * Every scenario gets its own context instance.
     * You can also pass arbitrary arguments to the
     * context constructor through behat.yml.
     */
    public function __construct(
        protected ManagerRegistry $doctrine,
        protected EntityManagerInterface $entityManager,
        protected DatabasePurger $databasePurger,
        protected PhoneNumberUtil $phoneNumberUtil,
        protected LoaderInterface $fixturesLoader,
        protected SettingsManager $settingsManager,
        protected OrderTimelineCalculator $orderTimelineCalculator,
        protected UserManipulator $userManipulator,
        protected AuthorizationServer $authorizationServer,
        protected Redis $redis,
        protected IriConverterInterface $iriConverter,
        protected HttpMessageFactoryInterface $httpMessageFactory,
        protected Redis $tile38,
        protected FakerGenerator $faker,
        protected OrderProcessorInterface $orderProcessor,
        protected OrderRepository $orderRepository,
        protected KernelInterface $kernel,
        protected UserManager $userManager,
        protected CollectionManager $typesenseCollectionManager,
        protected MockDateSubscriber $mockDateSubscriber,
        protected OrderManager $orderManager,
        protected OrderNumberAssigner $orderNumberAssigner,
        protected PropertyAccessorInterface $propertyAccessor,
        protected LoggerInterface $logger,
    )
    {
        $this->tokens = [];
        $this->oAuthTokens = [];
        $this->apiKeys = [];
    }

    protected function getContainer()
    {
        $container = $this->kernel->getContainer();

        // Sylius 2 made its services private by default, and the steps below
        // pull factories, managers and modifiers straight out of the container.
        // test.service_container is the one that still hands those over; it is
        // what the framework provides tests for exactly this, and it only
        // exists in the test environment.
        if ($container->has('test.service_container')) {
            return $container->get('test.service_container');
        }

        return $container;
    }

    #[BeforeScenario]
    public function logScenarioName(BeforeScenarioScope $scope)
    {
        $scenario = $scope->getScenario();
        $this->logger->info(sprintf("TestRun: Before test: %s", $scenario->getTitle()));
    }

    #[BeforeScenario]
    public function gatherContexts(BeforeScenarioScope $scope)
    {
        /** @var \Behat\Behat\Context\Environment\InitializedContextEnvironment */
        $environment = $scope->getEnvironment();

        $this->restContext = $environment->getContext('Behatch\Context\RestContext');
        $this->minkContext = $environment->getContext('Behat\MinkExtension\Context\MinkContext');
    }

    #[BeforeScenario]
    public function clearData()
    {
        $this->databasePurger->purge();
        $this->theRedisDatabaseIsEmpty();

    }

    #[BeforeScenario]
    public function resetSequences()
    {
        $this->databasePurger->resetSequences();
    }

    #[BeforeScenario]
    public function clearAuthentication()
    {
        $this->tokens = [];
        $this->oAuthTokens = [];
    }

    #[BeforeScenario]
    public function setupMandatoryEntities()
    {
        $this->fixturesLoader->load([
            __DIR__.'/../../fixtures/ORM/settings_mandatory.yml',
            __DIR__.'/../../fixtures/ORM/sylius_channels.yml',
            __DIR__.'/../../fixtures/ORM/shift_activities_mandatory.yml'
        ], $_SERVER, [], PurgeMode::createNoPurgeMode());
    }

    #[BeforeScenario]
    public function createTypesenseCollections()
    {
        $defs = $this->typesenseCollectionManager->getCollectionDefinitions();

        foreach ($defs as $name => $def) {
            try {
                $this->typesenseCollectionManager->deleteCollection($name);
            } catch (ObjectNotFound $e) {}

            $this->typesenseCollectionManager->createCollection($name);
        }
    }

    #[AfterScenario]
    public function unSetCarbon()
    {
        Carbon::setTestNow();

        $this->redis->del('datetime:now');
    }

    #[AfterScenario]
    public function disableMaintenance()
    {
        $this->redis->del('maintenance');
    }

    /**
     * @see https://pscheit.medium.com/display-a-short-stacktrace-in-behat-for-php-when-test-as-thrown-an-exception-df65ab85ddb2
     */
    #[AfterStep]
    public function printSmallStacktraceAfterFailure(AfterStepScope $scope)
    {
        $testResult = $scope->getTestResult();
        if ($testResult->getResultCode() === TestResult::FAILED) {
            if ($testResult instanceof ExceptionResult && $testResult->hasException()) {
                print mb_substr($testResult->getException()->getTraceAsString(), 0, 250);
            }
        }
    }

    #[Given('the :filterName filter is disabled')]
    public function theFilterIsDisabled(string $filterName): void
    {
        $this->entityManager->getFilters()->disable($filterName);
    }

    #[Given('the :filterName filter is enabled')]
    public function theFilterIsEnabled(string $filterName): void
    {
        $this->entityManager->getFilters()->enable($filterName);
    }

    #[Given('there is a Zelty order with zelty id :zeltyId in state :state')]
    public function thereIsAZeltyOrderInState(int $zeltyId, string $state): void
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)
            ->findOneBy(['zeltyApiKey' => 'test-zelty-api-key']);

        $order = $this->getContainer()->get('sylius.factory.order')
            ->createForRestaurant($restaurant);

        $order->setState($state);
        $order->setZeltyOrderId($zeltyId);

        $this->entityManager->persist($order);
        $this->entityManager->flush();
    }

    #[Given('the fixtures file :filename is loaded')]
    public function theFixturesFileIsLoaded($filename)
    {
        $filename = $this->transformFixtureFilename($filename);

        $this->fixturesLoader->load([ $filename ], $_SERVER, [], PurgeMode::createNoPurgeMode());

        // Flush changes made by custom processors
        $this->entityManager->flush();
    }

    #[Given('the fixtures files are loaded:')]
    public function theFixturesFilesAreLoaded(TableNode $table)
    {
        $filenames = array_map(function (array $row) {
            return $this->transformFixtureFilename(current($row));
        }, $table->getRows());

        $this->fixturesLoader->load($filenames, $_SERVER, [], PurgeMode::createNoPurgeMode());

        // Flush changes made by custom processors
        $this->entityManager->flush();
    }

    #[Given('the fixtures file :filename is loaded with purge')]
    public function theFixturesFileIsLoadedWithPurge($filename)
    {
        $filename = $this->transformFixtureFilename($filename);

        $this->fixturesLoader->load([ $filename ], $_SERVER);

        // Flush changes made by custom processors
        $this->entityManager->flush();
    }

    #[Given('the fixtures files are loaded with purge:')]
    public function theFixturesFilesAreLoadedWithPurge(TableNode $table)
    {
        $filenames = array_map(function (array $row) {
            return $this->transformFixtureFilename(current($row));
        }, $table->getRows());

        $this->fixturesLoader->load($filenames, $_SERVER);

        // Flush changes made by custom processors
        $this->entityManager->flush();
    }

    private function transformFixtureFilename($filename)
    {
        $dir = __DIR__.'/../../fixtures/ORM/';

        return $dir . $filename;
    }

    #[Given('the redis database is empty')]
    public function theRedisDatabaseIsEmpty()
    {
        foreach ($this->redis->keys('*') as $key) {
            if ($key === 'coopcycle_test:messages') {
                continue;
            }
            $this->redis->del($key);
        }
    }

    #[Given('the current time is :datetime')]
    public function currentTimeIs(string $datetime)
    {
        Carbon::setTestNow(Carbon::parse($datetime));

        $this->redis->set('datetime:now', Carbon::now()->toAtomString());

        // Mock createdAt and updatedAt fields in the database
        $this->entityManager->getEventManager()->addEventListener(
            ['prePersist', 'preUpdate'],
            $this->mockDateSubscriber
        );
    }

    #[Given('the maintenance mode is on')]
    public function enableMaintenance()
    {
        $this->redis->set('maintenance', '1');
    }

    #[Given('the async messages are consumed')]
    #[Given('the async messages are consumed with time limit :timeLimit seconds')]
    public function theAsyncMessagesAreConsumed(int $timeLimit = 5)
    {
        // https://symfony.com/doc/6.4/console/command_in_controller.html
        $application = new Application($this->kernel);
        $application->setAutoExit(false);

        $input = new ArrayInput([
            'command' => 'messenger:consume',
            'receivers' => ['async'],
            '--time-limit' => $timeLimit,
            '--env' => 'test',
        ]);

        $output = new BufferedOutput();
        $application->run($input, $output);

        $content = $output->fetch();

        // Fo debugging
        // dump($content);
    }

    private function createUser($username, $email, $password, array $data = [])
    {
        if (!$user = $this->userManager->findUserByUsername($username)) {
            $enabled = isset($data['enabled']) ? filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN) : true;
            $user = $this->userManipulator->create($username, $password, $email, $enabled, false);
        }

        $needsUpdate = false;

        if (isset($data['telephone'])) {
            $phoneNumber = $this->phoneNumberUtil->parse($data['telephone'], 'FR');
            $user->setTelephone($phoneNumber);
            $needsUpdate = true;
        }

        if (isset($data['givenName'])) {
            $user->setGivenName($data['givenName']);
            $needsUpdate = true;
        }

        if (isset($data['familyName'])) {
            $user->setFamilyName($data['familyName']);
            $needsUpdate = true;
        }

        if (isset($data['confirmationToken'])) {
            $user->setConfirmationToken($data['confirmationToken']);
            $needsUpdate = true;
        }

        if (isset($data['passwordRequestAge'])) {
            $ageInSeconds = new \DateInterval('PT'.$data['passwordRequestAge']."S");

            $timestamp = new \DateTime();
            $timestamp->sub($ageInSeconds);

            $user->setPasswordRequestedAt($timestamp);
            $needsUpdate = true;
        }

        if (isset($data['stripeCustomerId'])) {
            $user->setStripeCustomerId($data['stripeCustomerId']);
            $needsUpdate = true;
        }

        if ($needsUpdate) {
            $this->userManager->updateUser($user);
        }
    }

    #[Given('there is a guest customer with email :email')]
    public function thereIsAGuestCustomerWithEmail(string $email): void
    {
        $customer = new Customer();
        $customer->setEmail($email);
        $customer->setEmailCanonical(strtolower($email));

        $this->entityManager->persist($customer);
        $this->entityManager->flush();
    }

    #[Given('the user is loaded:')]
    public function theUserIsLoaded(TableNode $table)
    {
        $data = $table->getRowsHash();

        $this->createUser($data['username'], $data['email'], $data['password'], $data);
    }

    #[Given('the user :username is loaded:')]
    public function theUserWithUsernameIsLoaded($username, TableNode $table)
    {
        $data = $table->getRowsHash();

        $this->createUser($username, $data['email'], $data['password'], $data);
    }

    #[Given('the courier is loaded:')]
    public function theCourierIsLoaded(TableNode $table)
    {
        $data = $table->getRowsHash();

        $this->theUserIsLoaded($table);

        $user = $this->userManager->findUserByUsername($data['username']);
        $user->addRole('ROLE_COURIER');

        $this->userManager->updateUser($user);
    }

    #[Given('the user :username has role :role')]
    public function theUserHasRole($username, $role)
    {
        $user = $this->userManager->findUserByUsername($username);
        $user->addRole($role);

        $this->userManager->updateUser($user);
    }

    #[Given('the courier :username is loaded:')]
    public function theCourierWithUsernameIsLoaded($username, TableNode $table)
    {
        $data = $table->getRowsHash();

        $this->theUserWithUsernameIsLoaded($username, $table);

        $user = $this->userManager->findUserByUsername($username);
        $user->addRole('ROLE_COURIER');

        $this->userManager->updateUser($user);
    }

    #[Given('the user :username has delivery address:')]
    public function theUserHasDeliveryAddress($username, TableNode $table)
    {
        $data = $table->getRowsHash();

        $em = $this->doctrine->getManagerForClass(Address::class);

        $user = $this->userManager->findUserByUsername($username);

        list($lat, $lng) = explode(',', $data['geo']);

        $address = new Address();
        $address->setStreetAddress($data['streetAddress']);
        $address->setPostalCode(isset($data['streetAddress']) ? $data['streetAddress'] : 75000);
        $address->setAddressLocality(isset($data['addressLocality']) ? $data['addressLocality'] : 'Paris');
        $address->setGeo(new GeoCoordinates(trim($lat), trim($lng)));

        $user->addAddress($address);

        $em->flush();
    }

    #[Given('the user :username is authenticated')]
    public function theUserIsAuthenticated($username)
    {
        $jwtManager = $this->getContainer()->get('lexik_jwt_authentication.jwt_manager');

        $user = $this->userManager->findUserByUsername($username);
        $token = $jwtManager->create($user);

        $this->tokens[$username] = $token;
    }

    #[Given('the store with name :storeName has an API key')]
    public function theStoreWithNameHasAnApiKey($storeName)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $apiKey = sprintf('ak_%s', hash('sha512', random_bytes(32)));

        $apiApp = new ApiApp();
        $apiApp->setName($storeName);
        $apiApp->setStore($store);
        $apiApp->setApiKey($apiKey);
        $apiApp->setType('api_key');

        $this->doctrine->getManagerForClass(ApiApp::class)->persist($apiApp);
        $this->doctrine->getManagerForClass(ApiApp::class)->flush();

        $this->apiKeys[$storeName] = $apiKey;
    }

    /**
     * `If-Match` carries an entity tag, which is a quoted string — the quotes
     * are part of the header, not Gherkin syntax, and a step argument cannot
     * carry them.
     *
     * @see \AppBundle\Api\Precondition\IfMatch
     */
    #[When('I add an If-Match header for version :version')]
    public function iAddAnIfMatchHeaderForVersion($version)
    {
        $this->restContext->iAddHeaderEqualTo('If-Match', sprintf('"%s"', $version));
    }

    #[When('I send an authenticated :method request to :url')]
    public function iSendAnAuthenticatedRequestTo($method, $url, ?PyStringNode $body = null)
    {
        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->jwt);
        $this->restContext->iSendARequestTo($method, $url, $body);
    }

    #[When('I send an authenticated :method request to :url with body:')]
    public function iSendAnAuthenticatedRequestToWithBody($method, $url, PyStringNode $body)
    {
        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->jwt);
        $this->restContext->iSendARequestTo($method, $url, $body);
    }

    #[When('the user :username sends a :method request to :url')]
    public function theUserSendsARequestTo($username, $method, $url)
    {
        if (!isset($this->tokens[$username])) {
            throw new \RuntimeException("User {$username} is not authenticated");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->tokens[$username]);
        $this->restContext->iSendARequestTo($method, $url);
    }

    #[Given('the IRI of the last response is remembered')]
    public function theIriOfTheLastResponseIsRemembered()
    {
        $data = json_decode($this->minkContext->getSession()->getPage()->getContent(), true);

        if (!isset($data['@id'])) {
            throw new \RuntimeException('The last response has no "@id"');
        }

        $this->rememberedIri = $data['@id'];
    }

    #[When('the user :username sends a :method request to the remembered IRI')]
    public function theUserSendsARequestToTheRememberedIri($username, $method)
    {
        if (null === $this->rememberedIri) {
            throw new \RuntimeException('No IRI has been remembered');
        }

        $this->theUserSendsARequestTo($username, $method, $this->rememberedIri);
    }

    #[When('the user :username sends a :method request to :url with body:')]
    public function theUserSendsARequestToWithBody($username, $method, $url, PyStringNode $body)
    {
        if (!isset($this->tokens[$username])) {
            throw new \RuntimeException("User {$username} is not authenticated");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->tokens[$username]);
        $this->restContext->iSendARequestTo($method, $url, $body);
    }

    #[When('the user :username sends a :method request to :url with parameters:')]
    public function theUserSendsARequestToWithParameters($username, $method, $url, TableNode $data)
    {
        if (!isset($this->tokens[$username])) {
            throw new \RuntimeException("User {$username} is not authenticated");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->tokens[$username]);
        $this->restContext->iSendARequestToWithParameters($method, $url, $data);
    }

    #[When('the user :username requests their shift calendar feed')]
    public function theUserRequestsTheirShiftCalendarFeed($username)
    {
        $user = $this->userManager->findUserByUsername($username);

        $feedUrl = $this->getContainer()
            ->get(CalendarFeed::class)
            ->getFeedUrl($user);

        // The feed is fetched anonymously (calendar apps have no session)
        $this->restContext->iSendARequestTo('GET', $feedUrl);
    }

    #[When('the user :username requests their shift calendar feed with an invalid token')]
    public function theUserRequestsTheirShiftCalendarFeedWithAnInvalidToken($username)
    {
        $user = $this->userManager->findUserByUsername($username);

        $this->restContext->iSendARequestTo('GET',
            sprintf('/calendar/shifts/%d/%s/shifts.ics', $user->getId(), str_repeat('0', 64)));
    }

    #[When('the OAuth client :clientName sends a :method request to :url')]
    public function theOAuthClientSendsARequestTo($clientName, $method, $url)
    {
        if (!isset($this->oAuthTokens[$clientName])) {
            throw new \RuntimeException("OAuth client {$clientName} is not authenticated");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->oAuthTokens[$clientName]);
        $this->restContext->iSendARequestTo($method, $url);
    }

    #[When('the OAuth client :clientName sends a :method request to :url with body:')]
    public function theOAuthClientSendsARequestToWithBody($clientName, $method, $url, PyStringNode $body)
    {
        if (!isset($this->oAuthTokens[$clientName])) {
            throw new \RuntimeException("OAuth client {$clientName} is not authenticated");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->oAuthTokens[$clientName]);
        $this->restContext->iSendARequestTo($method, $url, $body);
    }

    #[When('the store with name :storeName sends a :method request to :url')]
    public function theStoreWithNameSendsARequestTo($storeName, $method, $url)
    {
        if (!isset($this->apiKeys[$storeName])) {
            throw new \RuntimeException("API key for {$storeName} does not exist");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->apiKeys[$storeName]);
        $this->restContext->iSendARequestTo($method, $url);
    }

    #[When('the store with name :storeName sends a :method request to :url with body:')]
    public function theStoreWithNameSendsARequestToWithBody($storeName, $method, $url, PyStringNode $body)
    {
        if (!isset($this->apiKeys[$storeName])) {
            throw new \RuntimeException("API key for {$storeName} does not exist");
        }

        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer ' . $this->apiKeys[$storeName]);
        $this->restContext->iSendARequestTo($method, $url, $body);
    }

    #[Given('the tasks with comments matching :comments are assigned to :username')]
    public function theTaskWithCommentsMatchingAreAssignedTo($comments, $username)
    {
        $user = $this->doctrine->getRepository(User::class)->findOneBy(["username" => $username]);

        $qb = $this->doctrine
            ->getRepository(Task::class)
            ->createQueryBuilder('t')
            ->where('t.comments LIKE :comments')
            ->setParameter('comments', "%{$comments}%");

        $tasks = $qb->getQuery()->getResult();

        foreach ($tasks as $task) {
            $task->assignTo($user);
        }

        $this->doctrine->getManagerForClass(Task::class)->flush();
    }

    #[Given('the setting :name has value :value')]
    public function theSettingHasValue($name, $value)
    {
        $this->settingsManager->set($name, $value);
        $this->settingsManager->flush();
    }

    #[Given('the setting :name has value:')]
    public function theSettingHasMultilineValue(string $name, PyStringNode $value): void
    {
        $this->settingsManager->set($name, $value->getRaw());
        $this->settingsManager->flush();
    }

    #[Given('the restaurant with id :id has products:')]
    public function theRestaurantWithIdHasProducts($id, TableNode $table)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $productCodes = array_map(function ($row) {
            return $row['code'];
        }, $table->getColumnsHash());

        foreach ($productCodes as $productCode) {
            $product = $this->getContainer()->get('sylius.repository.product')->findOneByCode($productCode);
            $restaurant->addProduct($product);
        }

        $this->doctrine->getManagerForClass(LocalBusiness::class)->flush();
    }

    #[Given('the restaurant with id :id has menu:')]
    public function theRestaurantWithIdHasMenu($id, TableNode $table)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $menu = $this->getContainer()->get('sylius.factory.taxon')->createNew();
        $menu->setCode(Uuid::uuid4()->toString());
        $menu->setSlug(Uuid::uuid4()->toString());
        $menu->setName('Menu');

        $children = array_map(function ($row) {

            $section = $this->getContainer()->get('sylius.factory.taxon')->createNew();
            $section->setCode(Uuid::uuid4()->toString());
            $section->setSlug(Uuid::uuid4()->toString());
            $section->setName($row['section']);

            $product = $this->getContainer()->get('sylius.repository.product')->findOneByCode($row['product']);

            $section->addProduct($product);

            return $section;

        }, $table->getColumnsHash());

        foreach ($children as $child) {
            $menu->addChild($child);
        }

        $restaurant->addTaxon($menu);
        $restaurant->setMenuTaxon($menu);

        $this->doctrine->getManagerForClass(LocalBusiness::class)->flush();
    }

    #[Given('the store with name :name belongs to user :username')]
    public function theStoreWithNameBelongsToUser($name, $username)
    {
        $user = $this->userManager->findUserByUsername($username);

        $store = $this->doctrine->getRepository(Store::class)->findOneByName($name);

        $user->addStore($store);
        $this->userManager->updateUser($user);
    }

    #[Given('the store with name :name has cash on delivery enabled')]
    public function theStoreWithNameHasCashOnDeliveryEnabled($name)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($name);
        $store->setCashOnDeliveryEnabled(true);

        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('the restaurant with id :id belongs to user :username')]
    public function theRestaurantWithIdBelongsToUser($id, $username)
    {
        $user = $this->userManager->findUserByUsername($username);

        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $user->addRestaurant($restaurant);
        $this->userManager->updateUser($user);
    }

    /**
     * FIXME Too complicated, too low level
     */
    private function createRandomOrder(LocalBusiness $restaurant, UserInterface $user, ?\DateTime $shippedAt = null)
    {
        $order = $this->getContainer()->get('sylius.factory.order')
            ->createForRestaurant($restaurant);

        $order->setCustomer($user->getCustomer());

        if (null === $shippedAt) {
            // FIXME Using next opening date makes results change randomly
            $shippedAt = clone $restaurant->getNextOpeningDate();
            $shippedAt->modify('+30 minutes');
        }

        $rangeLower = clone $shippedAt;
        $rangeUpper = clone $shippedAt;

        $rangeLower->modify('-5 minutes');
        $rangeUpper->modify('+5 minutes');

        $range = new TsRange();
        $range->setLower($rangeLower);
        $range->setUpper($rangeUpper);

        $order->setShippingTimeRange($range);

        // FIXME Allow specifying an address in test
        $order->setShippingAddress($restaurant->getAddress());
        $order->setBillingAddress($restaurant->getAddress());

        $order->setTimeline($this->orderTimelineCalculator->calculate($order));

        foreach ($restaurant->getProducts() as $product) {

            $variant = $product->getVariants()->first();
            $item = $this->getContainer()->get('sylius.factory.order_item')->createNew();

            $item->setVariant($variant);
            $item->setUnitPrice($variant->getPrice());

            $this->getContainer()->get('sylius.modifier.order_item_quantity')->modify($item, 1);
            $this->getContainer()->get('sylius.modifier.order')->addToOrder($order, $item);
        }

        $this->orderProcessor->process($order);

        return $order;
    }

    // FIXME This assumes the order is in state "new"
    #[Given('the user :username has ordered something at the restaurant with id :id')]
    public function theUserHasOrderedSomethingAtTheRestaurantWithId($username, $id)
    {
        $user = $this->userManager->findUserByUsername($username);

        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $order = $this->createRandomOrder($restaurant, $user);
        $order->setState(OrderInterface::STATE_NEW);

        $this->getContainer()->get('sylius.manager.order')->persist($order);
        $this->getContainer()->get('sylius.manager.order')->flush();
    }

    #[Given('the user :username has ordered something for :date at the restaurant with id :id')]
    public function theUserHasOrderedSomethingForAtRestaurantWithId($username, $date, $id)
    {
        $user = $this->userManager->findUserByUsername($username);

        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $order = $this->createRandomOrder($restaurant, $user, new \DateTime($date));
        $order->setState(OrderInterface::STATE_NEW);

        $this->getContainer()->get('sylius.manager.order')->persist($order);
        $this->getContainer()->get('sylius.manager.order')->flush();
    }

    #[Given('the user :username has ordered something for :date at the restaurant with id :id and the order is fulfilled')]
    public function theUserHasOrderedSomethingForAtRestaurantWithIdAndTheOrderIsFulfilled($username, $date, $id)
    {
        $user = $this->userManager->findUserByUsername($username);

        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $order = $this->createRandomOrder($restaurant, $user, new \DateTime($date));

        $this->orderProcessor->process($order);

        foreach ($order->getPayments() as $payment) {
            // Make sure payment is in a state that allows transition to "completed"
            $payment->setState(PaymentInterface::STATE_AUTHORIZED);
        }

        $this->getContainer()->get('sylius.manager.order')->persist($order);
        $this->getContainer()->get('sylius.manager.order')->flush();

        // Make sure order is in a state that allows transition to "fulfilled"
        // @see AppBundle\Domain\Order\Workflow\Guard::isFulfillable

        $order->setState(OrderInterface::STATE_NEW);
        $this->orderNumberAssigner->assignNumber($order);
        $this->orderManager->accept($order);

        $order->getDelivery()->getDropoff()->setStatus(Task::STATUS_DONE);
        $this->orderManager->fulfill($order);

        Assert::assertEquals(OrderInterface::STATE_FULFILLED, $order->getState());

        $this->getContainer()->get('sylius.manager.order')->persist($order);
        $this->getContainer()->get('sylius.manager.order')->flush();
    }

    #[Given('the product with code :code is soft deleted')]
    public function softDeleteProductWithCode($code)
    {
        $product = $this->getContainer()
            ->get('sylius.repository.product')
            ->findOneByCode($code);

        $em = $this->getContainer()->get('sylius.manager.product');

        $em->remove($product);
        $em->flush();
    }

    #[Given('the store with name :storeName has an OAuth client named :clientName')]
    #[Given('the store with name :storeName has an OAuth client named :clientName with scope :scope')]
    public function createOauthClientForStore($storeName, $clientName, $scope = null)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $identifier = hash('md5', random_bytes(16));
        $secret = hash('sha512', random_bytes(32));

        $client = new OAuthClient($storeName, $identifier, $secret);
        $client->setActive(true);

        $clientCredentials = new Grant(OAuth2Grants::CLIENT_CREDENTIALS);
        $client->setGrants($clientCredentials);

        if (is_null($scope)) {
            $client->setScopes(new Scope('tasks'), new Scope('deliveries'));
        } else {
            $client->setScopes(new Scope($scope));
        }

        $apiApp = new ApiApp();
        $apiApp->setOauth2Client($client);
        $apiApp->setName($clientName);
        $apiApp->setStore($store);

        $this->doctrine->getManagerForClass(ApiApp::class)->persist($apiApp);
        $this->doctrine->getManagerForClass(ApiApp::class)->flush();
    }

    #[Given('the restaurant with name :restaurantName has an OAuth client named :clientName')]
    public function createOauthClientForRestaurant($restaurantName, $clientName)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->findOneByName($restaurantName);

        $identifier = hash('md5', random_bytes(16));
        $secret = hash('sha512', random_bytes(32));

        $client = new OAuthClient($restaurantName, $identifier, $secret);
        $client->setActive(true);

        $clientCredentials = new Grant(OAuth2Grants::CLIENT_CREDENTIALS);
        $client->setGrants($clientCredentials);

        $ordersScope = new Scope('orders');
        $client->setScopes($ordersScope);

        $apiApp = new ApiApp();
        $apiApp->setOauth2Client($client);
        $apiApp->setName($clientName);
        $apiApp->setShop($restaurant);

        $this->doctrine->getManagerForClass(ApiApp::class)->persist($apiApp);
        $this->doctrine->getManagerForClass(ApiApp::class)->flush();
    }

    #[Given('the OAuth client with name :name has an access token')]
    public function createAccessTokenForOauthClient($name)
    {
        $apiApp = $this->doctrine->getRepository(ApiApp::class)->findOneByName($name);

        $oAuthClient = $apiApp->getOauth2Client();

        $identifier = $oAuthClient->getIdentifier();
        $secret = $oAuthClient->getSecret();

        $body = [
            'grant_type' => 'client_credentials',
            'scope' => implode(' ', array_map(fn(Scope $scope) => (string) $scope, $oAuthClient->getScopes())),
        ];

        $request = $this->httpMessageFactory->createRequest(
            Request::create('/uri', $method = 'POST', $parameters = $body, $cookies = [], $files = [], $server = [
                'HTTP_AUTHORIZATION' => sprintf('Basic %s', base64_encode(sprintf('%s:%s', $identifier, $secret))),
            ], $content = null)
        );
        $response = $this->httpMessageFactory->createResponse(new Response());

        $response = $this->authorizationServer->respondToAccessTokenRequest($request, $response);

        $data = json_decode($response->getBody(), true);

        $this->oAuthTokens[$name] = $data['access_token'];
    }

    #[Given('the store with name :storeName has check expression :expression')]
    public function storeHasCheckExpression($storeName, $expression)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $store->setCheckExpression($expression);

        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('the user :username has created a cart at restaurant with id :id')]
    public function theUserHasCreatedACartAtRestaurantWithId($username, $id)
    {
        $user = $this->userManager->findUserByUsername($username);

        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $cart = $this->getContainer()->get('sylius.factory.order')
            ->createForRestaurant($restaurant);

        $cart->setCustomer($user->getCustomer());

        $this->orderProcessor->process($cart);

        $this->getContainer()->get('sylius.manager.order')->persist($cart);
        $this->getContainer()->get('sylius.manager.order')->flush();
    }

    #[Given('a guest has added a payment to order at restaurant with id :id')]
    public function aGuestAddAPaymentToOrderAtRestaurantWithId($id)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);
        $order = $this->getLastCartFromRestaurant($restaurant);

        $payment = $this->getContainer()->get('sylius.factory.payment')->createNew();

        $payment->setMethod($this->getContainer()->get('sylius.repository.payment_method')->findOneBy(['code' => 'card']));

        $order->addPayment($payment);

        $this->orderProcessor->process($order);

        $this->getContainer()->get('sylius.manager.order')->persist($order);
        $this->getContainer()->get('sylius.manager.order')->flush();
    }

    #[Given('there is a cart at restaurant with id :id')]
    public function createCartAtRestaurantWithId($id)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $cart = $this->getContainer()->get('sylius.factory.order')
            ->createForRestaurant($restaurant);

        $this->getContainer()->get('sylius.manager.order')->persist($cart);
        $this->getContainer()->get('sylius.manager.order')->flush();

        return $cart;
    }

    private function getLastCartFromRestaurant(LocalBusiness $restaurant)
    {
        $carts = $this->orderRepository
            ->findCartsByRestaurant($restaurant);

        uasort($carts, function ($a, $b) {
            if ($a->getCreatedAt() === $b->getCreatedAt()) {
                return $a->getId() < $b->getId() ? -1 : 1;
            }
            return $a->getCreatedAt() < $b->getCreatedAt() ? -1 : 1;
        });

        return array_pop($carts);
    }

    #[Given('there is a token for the last cart at restaurant with id :id')]
    public function thereIsATokenForTheLastCartAtRestaurantWithId($id)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);
        $cart = $this->getLastCartFromRestaurant($restaurant);

        $jwtEncoder = $this->getContainer()->get('lexik_jwt_authentication.encoder');

        $payload = [
            'sub' => $this->iriConverter->getIriFromResource($cart, \ApiPlatform\Api\UrlGeneratorInterface::ABS_URL),
        ];
        $this->jwt = $jwtEncoder->encode($payload);
    }

    #[Given('there is an expired token for the last cart at restaurant with id :id')]
    public function thereIsAnExpiredTokenForTheLastCartAtRestaurantWithId($id)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);
        $cart = $this->getLastCartFromRestaurant($restaurant);

        $jwtEncoder = $this->getContainer()->get('lexik_jwt_authentication.encoder');

        $payload = [
            'sub' => $this->iriConverter->getIriFromResource($cart, \ApiPlatform\Api\UrlGeneratorInterface::ABS_URL),
            'exp' => time() - (60 * 60),
        ];
        $this->jwt = $jwtEncoder->encode($payload);
    }

    #[Given('the client is authenticated with last response token')]
    public function theClientIsAuthenticatedWithLastResponseToken()
    {
        $content = $this->minkContext->getSession()->getPage()->getContent();

        $data = json_decode($content, true);

        $this->jwt = $data['token'];
    }

    #[When('the :headerName header contains last response token')]
    public function theHeaderContainsLastResponseToken($headerName)
    {
        $content = $this->minkContext->getSession()->getPage()->getContent();

        $data = json_decode($content, true);

        $this->restContext->iAddHeaderEqualTo($headerName, sprintf('Bearer %s', $data['token']));
    }

    #[When('the :headerName header contains a token for the last cart at restaurant with id :id')]
    public function theHeaderContainsATokenForTheLastCartAtRestaurantWithId($headerName, $id)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);
        $cart = $this->getLastCartFromRestaurant($restaurant);

        $jwtEncoder = $this->getContainer()->get('lexik_jwt_authentication.encoder');

        $payload = [
            'sub' => $this->iriConverter->getIriFromResource($cart, \ApiPlatform\Api\UrlGeneratorInterface::ABS_URL),
        ];

        $this->restContext->iAddHeaderEqualTo($headerName, sprintf('Bearer %s', $jwtEncoder->encode($payload)));
    }

    #[Given('the restaurant with id :id is closed between :start and :end')]
    public function theRestaurantWithIdIsClosedBetweenAnd($id, $start, $end)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);

        $closingRule = new ClosingRule();
        $closingRule->setStartDate(new \DateTime($start));
        $closingRule->setEndDate(new \DateTime($end));

        $restaurant->addClosingRule($closingRule);

        $em = $this->doctrine->getManagerForClass(LocalBusiness::class);
        $em->flush();
    }

    #[Then('the Tile38 collection :collectionName should contain key :keyName with point :value')]
    public function assertTile38CollectionContainsKeyWithPoint($collectionName, $keyName, $value)
    {
        $response =
            $this->tile38->rawCommand('GET', $collectionName, $keyName);

        [ $latitude, $longitude, $timestamp ] = explode(',', $value);

        // {"type":"Point","coordinates":[2.352222,48.856613,1527855030]}

        $data = json_decode($response, true);

        Assert::assertArrayHasKey('type', $data);
        Assert::assertArrayHasKey('coordinates', $data);
        Assert::assertEquals([ $longitude, $latitude, $timestamp ], $data['coordinates']);
    }

    #[Given('the user :username has a remote push token with value :value for platform :platform')]
    public function userHasRemotePushTokenWithValueForPlatform($username, $value, $platform)
    {
        $user = $this->userManager->findUserByUsername($username);

        $token = new RemotePushToken();
        $token->setToken($value);
        $token->setPlatform($platform);

        $user->addRemotePushToken($token);

        $this->userManager->updateUser($user);
    }

    #[Given('the restaurant with id :id has deposit-refund enabled')]
    public function enableDepositRefund($id)
    {
        $restaurant = $this->doctrine->getRepository(LocalBusiness::class)->find($id);
        $restaurant->setDepositRefundEnabled(true);

        $em = $this->doctrine->getManagerForClass(LocalBusiness::class);
        $em->flush();
    }

    #[Given('the product with code :code has reusable packaging :name enabled with unit :units')]
    public function enableReusablePackagingForProductWithQuantity($code, $name, $unit)
    {
        $product = $this->doctrine->getRepository(Product::class)->findOneByCode($code);
        $product->setReusablePackagingEnabled(true);

        $reusablePackaging = $this->doctrine->getRepository(ReusablePackaging::class)->findOneByName($name);

        $reusablePackagings = new ReusablePackagings();
        $reusablePackagings->setReusablePackaging($reusablePackaging);
        $reusablePackagings->setProduct($product);
        $reusablePackagings->setUnits($unit);

        $product->addReusablePackaging($reusablePackagings);

        $em = $this->doctrine->getManagerForClass(Product::class);
        $em->flush();
    }

    #[Then('all the tasks should belong to organization with name :orgName')]
    public function allTheTasksShouldBelongToOrganizationWithName($orgName)
    {
        $org = $this->doctrine->getRepository(Organization::class)->findOneByName($orgName);

        if (!$org) {
            throw new \RuntimeException(sprintf('Organization with name "%s" not found', $orgName));
        }

        $tasks = $this->doctrine->getRepository(Task::class)->findAll();

        foreach ($tasks as $task) {
            $organization = $task->getOrganization();
            if (!$organization || $organization !== $org) {
                Assert::fail(sprintf('Task #%d does not belong to organization with name "%s"', $task->getId(), $orgName));
            }
        }
    }

    #[Given('the store with name :storeName has imported tasks:')]
    public function theStoreWithNameHasImportedTasks($storeName, TableNode $table)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $group = new Task\Group();
        $group->setName(sprintf('Import %s', date('d/m H:i')));

        foreach ($table->getColumnsHash() as $data) {

            $latitude = $this->faker->latitude(48.85, 48.86);
            $longitude = $this->faker->longitude(2.33, 2.34);

            $address = new Address();
            $address->setStreetAddress($data['address.streetAddress']);
            $address->setGeo(new GeoCoordinates($latitude, $longitude));

            $task = new Task();

            $task->setType(strtoupper($data['type']));
            $task->setAfter(new \DateTime($data['after']));
            $task->setBefore(new \DateTime($data['before']));
            $task->setAddress($address);
            $task->setOrganization($store->getOrganization());

            $group->addTask($task);
        }

        $this->doctrine->getManagerForClass(Task\Group::class)->persist($group);
        $this->doctrine->getManagerForClass(Task\Group::class)->flush();
    }

    #[Given('a task with ref :ref exists and is attached to store with name :storeName')]
    public function aTaskWithRefExistsAndIsAttachedToStoreWithName($ref, $storeName)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $latitude = $this->faker->latitude(48.85, 48.86);
        $longitude = $this->faker->longitude(2.33, 2.34);

        $address = new Address();
        $address->setStreetAddress('1, Rue de Rivoli, Paris, France');
        $address->setGeo(new GeoCoordinates($latitude, $longitude));

        $task = new Task();

        $task->setType('dropoff');
        $task->setAfter(new \DateTime('+1 hour'));
        $task->setBefore(new \DateTime('+2 hours'));
        $task->setAddress($address);
        $task->setOrganization($store->getOrganization());
        $task->setRef($ref);

        $this->doctrine->getManagerForClass(Task::class)->persist($task);
        $this->doctrine->getManagerForClass(Task::class)->flush();
    }

    #[Given('the user :username has a refresh token :refreshToken')]
    public function theUserHasARefreshToken($username, $refreshToken)
    {
        $tok = new RefreshToken();
        $tok->setRefreshToken($refreshToken);
        $tok->setValid(new \DateTime('+1 hour'));
        $tok->setUsername($username);

        $this->doctrine->getManagerForClass(RefreshToken::class)->persist($tok);
        $this->doctrine->getManagerForClass(RefreshToken::class)->flush();
    }

    #[Given('the store with name :name is associated with Urbantz hub :hub')]
    public function theStoreWithNameIsAssociatedWithUrbantzHub($storeName, $hub)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $urbantzHub = new UrbantzHub();
        $urbantzHub->setStore($store);
        $urbantzHub->setHub($hub);

        $this->doctrine->getManagerForClass(UrbantzHub::class)->persist($urbantzHub);
        $this->doctrine->getManagerForClass(UrbantzHub::class)->flush();
    }

    #[Given('the geojson file :filename for a zone is loaded')]
    public function theZoneFileIsLoaded($filename)
    {
        $filePath = __DIR__.'/../../fixtures/'.$filename.'.geojson';

        $contents = file_get_contents($filePath);

        $data = json_decode($contents, true);

        /** @var \GeoJson\Feature\FeatureCollection */
        $geojson = GeoJson::jsonUnserialize($data);

        foreach ($geojson as $feature) {
            $zone = new Zone();
            $zone->setGeoJSON($feature->getGeometry()->jsonSerialize());
            $zone->setName($filename);
            $this->doctrine->getManagerForClass(Zone::class)->persist($zone);
        }

        $this->doctrine->getManagerForClass(Zone::class)->flush();
    }

    #[Given('the store with name :storeName has a check expression for zone :zoneName')]
    public function theStoreWithNameHasACheckExpressionForZone($storeName, $zoneName)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);
        $store->setCheckExpression(
            sprintf('in_zone(dropoff.address, "%s")', $zoneName)
        );
        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('the store with name :storeName has order creation enabled')]
    public function theStoreWithNameHasOrderCreationEnabled($storeName)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);
        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('stripe client is ready to use')]
    public function theStripeClientIsReadyToUse()
    {
        $stripeMockApiBase = getenv('STRIPE_MOCK_API_BASE');
        if (!$stripeMockApiBase) {
            // By default, use Docker
            $stripeMockApiBase = 'http://stripe_mock:12111';
        }

        Stripe::$apiBase = $stripeMockApiBase;
    }

    #[Given('the task with id :taskId belongs to organization with name :orgName')]
    public function theTaskWithIdBelongsToOrganizationWithName($taskId, $orgName)
    {
        $task = $this->doctrine->getRepository(Task::class)->find($taskId);
        $organization = $this->doctrine->getRepository(Organization::class)->findOneByName($orgName);

        $task->setOrganization($organization);

        $this->doctrine->getManagerForClass(Task::class)->flush();
    }

    #[Given('the store with name :storeName has pricing rule set :ruleSetName')]
    public function theStoreWithNameHasPricingRuleSet($storeName, $ruleSetName)
    {
        $ruleSet = $this->doctrine->getRepository(PricingRuleSet::class)->findOneByName($ruleSetName);
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $store->setPricingRuleSet($ruleSet);

        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('the store with name :storeName has failure reason set :failureReasonSet')]
    public function theStoreWithNameHasFailureReasonSet($storeName, $failureReasonSet)
    {
        $failureReasonSet = $this->doctrine->getRepository(FailureReasonSet::class)->findOneByName($failureReasonSet);
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $store->setFailureReasonSet($failureReasonSet);

        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('the store with name :storeName has a default courier with username :username')]
    public function theStoreWithNameHasADefaultCourierWithUsername($storeName, $username)
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);
        $user = $this->userManager->findUserByUsername($username);

        $store->setDefaultCourier($user);

        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Then('the database should contain an order with a total price :price')]
    public function theDatabaseShouldContainAnOrderWithATotalPrice($price)
    {
        $order = $this->doctrine->getRepository(Order::class)->findOneBy(['total' => $price]);

        if (null === $order) {
            Assert::fail(sprintf('No order found with total price %s', $price));
        }
    }

    #[Then('the database should contain :count order')]
    #[Then('the database should contain :count orders')]
    public function theDatabaseShouldContainOrders($count): void
    {
        $orders = $this->doctrine->getRepository(Order::class)->findAll();

        Assert::assertCount((int) $count, $orders);
    }

    #[Then('the database should contain :count task')]
    #[Then('the database should contain :count tasks')]
    public function theDatabaseShouldContainTasks($count): void
    {
        $tasks = $this->doctrine->getRepository(Task::class)->findAll();

        Assert::assertCount((int) $count, $tasks);
    }

    #[Then('the database should contain a payment with method :methodCode and amount :amount')]
    public function theDatabaseShouldContainAPaymentWithMethod($methodCode, $amount)
    {
        $paymentMethodRepository = $this->getContainer()->get('sylius.repository.payment_method');
        $paymentRepository = $this->getContainer()->get('sylius.repository.payment');

        $paymentMethod = $paymentMethodRepository->findOneByCode($methodCode);

        if (null === $paymentMethod) {
            Assert::fail(sprintf('No payment method found with code %s', $methodCode));
        }

        $payment = $paymentRepository->findOneBy(['method' => $paymentMethod]);

        if (null === $payment) {
            Assert::fail(sprintf('No payment found with method code %s', $methodCode));
        }

        Assert::assertEquals((int) $amount, $payment->getAmount(), sprintf(
            'Expected payment amount to be %d, but got %d',
            (int) $amount,
            $payment->getAmount()
        ));
    }

    #[Then('the database entity :className should have a property :fieldName with value :value')]
    public function theDatabaseEntityShouldHaveAPropertyWithValue($className, $fieldName, $value)
    {
        $object = $this->doctrine->getRepository($className)->findOneBy([$fieldName => $value]);

        if (null === $object) {
            Assert::fail(sprintf('No %s found with %s = %s', $className, $fieldName, $value));
        }
    }

    #[Then('the database entity :className with id :id should have a property :fieldName with value :value')]
    public function theDatabaseEntityWithIdShouldHaveAPropertyWithValue($className, $id, $fieldName, $value): void
    {
        $object = $this->doctrine->getRepository($className)->find($id);

        Assert::assertEquals($value, $this->propertyAccessor->getValue($object, $fieldName));
    }

    #[Given('the store with name :name has document :document')]
    public function theStoreWithNameHasDocument($name, $document): void
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($name);
        $store->setDocument($document);

        $this->doctrine->getManagerForClass(Store::class)->flush();
    }

    #[Given('there is an OAuth client named :name with scopes :scopes')]
    public function createOauthClientWithScopes($name, $scopes): void
    {
        $identifier = hash('md5', random_bytes(16));
        $secret = hash('sha512', random_bytes(32));

        $client = new OAuthClient($name, $identifier, $secret);
        $client->setActive(true);

        $clientCredentials = new Grant(OAuth2Grants::CLIENT_CREDENTIALS);
        $client->setGrants($clientCredentials);

        $scopes = array_map(fn ($s) => new Scope($s), explode(',', $scopes));

        $client->setScopes(...$scopes);

        $apiApp = new ApiApp();
        $apiApp->setOauth2Client($client);
        $apiApp->setName($name);
        // $apiApp->setStore($store);

        $this->doctrine->getManagerForClass(ApiApp::class)->persist($apiApp);
        $this->doctrine->getManagerForClass(ApiApp::class)->flush();
    }

    #[Given('the OAuth client with name :name has an access token with scope :scope')]
    public function createAccessTokenForOauthClientWithScopes(string $name, string $scope)
    {
        $apiApp = $this->doctrine->getRepository(ApiApp::class)->findOneByName($name);

        $oAuthClient = $apiApp->getOauth2Client();

        $identifier = $oAuthClient->getIdentifier();
        $secret = $oAuthClient->getSecret();

        $body = [
            'grant_type' => 'client_credentials',
            'scope' => $scope,
        ];

        $request = $this->httpMessageFactory->createRequest(
            Request::create('/uri', $method = 'POST', $parameters = $body, $cookies = [], $files = [], $server = [
                'HTTP_AUTHORIZATION' => sprintf('Basic %s', base64_encode(sprintf('%s:%s', $identifier, $secret))),
            ], $content = null)
        );
        $response = $this->httpMessageFactory->createResponse(new Response());

        $response = $this->authorizationServer->respondToAccessTokenRequest($request, $response);

        $data = json_decode($response->getBody(), true);

        $this->oAuthTokens[$name] = $data['access_token'];
    }

    #[Given('the PHP memory limit is set to :value')]
    public function setPhpMemoryLimit($value): void
    {
        ini_set('memory_limit', $value);
    }

    #[Given('the tasks with ids :ids are assigned to :username')]
    public function theTasksWithIdsAreAssignedTo($ids, $username): void
    {
        $user = $this->doctrine->getRepository(User::class)->findOneBy(["username" => $username]);

        foreach (explode(',', $ids) as $id) {
            $task = $this->doctrine->getRepository(Task::class)->find($id);
             $task->assignTo($user);
        }

        $this->doctrine->getManagerForClass(Task::class)->flush();
    }

    // --- Shopify steps ---

    private function getShopifyShop(string $shopDomain): ShopifyShop
    {
        $shop = $this->doctrine->getRepository(ShopifyShop::class)->findOneBy(['shopDomain' => $shopDomain]);
        if (!$shop) {
            throw new \RuntimeException("ShopifyShop not found for domain: {$shopDomain}");
        }
        return $shop;
    }

    private function shopifyHmac(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    /**
     * The secret the app itself was configured with, rather than the raw
     * environment: the two have to agree or every compliance request is a 401,
     * and reading the container parameter makes that agreement structural.
     */
    private function shopifyGatewaySecret(): string
    {
        $secret = (string) $this->kernel->getContainer()->getParameter('shopify_gateway_secret');

        Assert::assertNotSame('', $secret,
            'SHOPIFY_GATEWAY_SECRET is empty, so the compliance endpoint rejects everything. Set it in .env.test.');

        return $secret;
    }

    private function createShopifyAddress(): Address
    {
        $address = new Address();
        $address->setStreetAddress('48, Rue de Rivoli, 75004 Paris, France');
        $address->setGeo(new GeoCoordinates(48.855, 2.352));

        return $address;
    }

    #[When('I send a Shopify webhook for shop :shopDomain with topic :topic and body:')]
    public function iSendShopifyWebhook(string $shopDomain, string $topic, PyStringNode $body): void
    {
        $shop = $this->getShopifyShop($shopDomain);
        $rawBody = $body->getRaw();
        $hmac = $this->shopifyHmac($rawBody, $shop->getWebhookSecret());

        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iAddHeaderEqualTo('X-Shopify-Topic', $topic);
        $this->restContext->iAddHeaderEqualTo('X-Shopify-Shop-Domain', $shopDomain);
        $this->restContext->iAddHeaderEqualTo('X-Shopify-Hmac-SHA256', $hmac);
        $this->restContext->iSendARequestTo('POST', '/api/shopify/webhook', $body);
    }

    #[When('I send a Shopify webhook for shop :shopDomain with topic :topic and invalid HMAC and body:')]
    public function iSendShopifyWebhookWithInvalidHmac(string $shopDomain, string $topic, PyStringNode $body): void
    {
        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iAddHeaderEqualTo('X-Shopify-Topic', $topic);
        $this->restContext->iAddHeaderEqualTo('X-Shopify-Shop-Domain', $shopDomain);
        $this->restContext->iAddHeaderEqualTo('X-Shopify-Hmac-SHA256', base64_encode('invalid'));
        $this->restContext->iSendARequestTo('POST', '/api/shopify/webhook', $body);
    }

    /**
     * The secret the app itself was configured with, rather than the raw
     * environment: the Zelty webhook endpoints fail closed, so the two have to
     * agree or every scenario is a 403.
     */
    private function zeltyWebhookSecret(): string
    {
        $secret = (string) $this->kernel->getContainer()->getParameter('zelty_webhook_secret');

        Assert::assertNotSame('', $secret,
            'ZELTY_WEBHOOK_SECRET is empty, so the Zelty webhooks are all rejected. Set it in .env.test.');

        return $secret;
    }

    #[When('I send a Zelty webhook to :path with body:')]
    public function iSendZeltyWebhook(string $path, PyStringNode $body): void
    {
        $signature = hash_hmac('sha256', $body->getRaw(), $this->zeltyWebhookSecret());

        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iAddHeaderEqualTo('x-zelty-hmac-sha256', $signature);
        $this->restContext->iSendARequestTo('POST', $path, $body);
    }

    #[When('I send a Zelty webhook to :path with an invalid signature and body:')]
    public function iSendZeltyWebhookWithInvalidSignature(string $path, PyStringNode $body): void
    {
        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iAddHeaderEqualTo('x-zelty-hmac-sha256', 'invalid-signature');
        $this->restContext->iSendARequestTo('POST', $path, $body);
    }

    #[When('I send an unsigned Zelty webhook to :path with body:')]
    public function iSendUnsignedZeltyWebhook(string $path, PyStringNode $body): void
    {
        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iSendARequestTo('POST', $path, $body);
    }

    #[Given('a Shopify order :shopifyOrderId exists for shop :shopDomain with a delivery')]
    public function aShopifyOrderExistsWithDelivery(string $shopifyOrderId, string $shopDomain): void
    {
        $shop = $this->getShopifyShop($shopDomain);

        $delivery = new Delivery();

        // Both tasks need a geocoded address: TaskCollectionSubscriber computes
        // the distance on persist and dereferences the address' coordinates.
        foreach ($delivery->getTasks() as $task) {
            $task->setAddress($this->createShopifyAddress());
            // done_after / done_before are NOT NULL.
            $task->setAfter(new \DateTime('2026-07-15 10:00:00'));
            $task->setBefore(new \DateTime('2026-07-15 12:00:00'));
        }

        // The dropoff carries the customer's personal data, which is what the
        // compliance scenarios assert on.
        $dropoff = $delivery->getDropoff();
        $dropoff->getAddress()->setContactName('John Doe');
        $dropoff->getAddress()->setTelephone(
            $this->phoneNumberUtil->parse('+33600000000', 'FR')
        );
        $dropoff->setComments('Ring twice');

        $shop->getStore()->addDelivery($delivery);
        $this->entityManager->persist($delivery);

        $order = new ShopifyOrder();
        $order->setShopifyOrderId($shopifyOrderId);
        $order->setShopifyOrderName('#' . $shopifyOrderId);
        $order->setDelivery($delivery);
        $order->setShop($shop);
        $this->entityManager->persist($order);

        $this->entityManager->flush();
    }

    #[Then('a delivery should have been created for Shopify order :shopifyOrderId')]
    public function aDeliveryShouldHaveBeenCreatedForShopifyOrder(string $shopifyOrderId): void
    {
        $shopifyOrder = $this->doctrine->getRepository(ShopifyOrder::class)
            ->findOneBy(['shopifyOrderId' => $shopifyOrderId]);

        Assert::assertNotNull($shopifyOrder, "No ShopifyOrder found for id {$shopifyOrderId}");
        Assert::assertNotNull($shopifyOrder->getDelivery(), "ShopifyOrder has no delivery");
    }

    #[When('I send a Shopify compliance request with topic :topic and body:')]
    public function iSendShopifyComplianceRequest(string $topic, PyStringNode $body): void
    {
        $payload = json_encode([
            'topic'   => $topic,
            'payload' => json_decode($body->getRaw(), true),
        ]);

        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iAddHeaderEqualTo(
            'Authorization',
            'Bearer ' . $this->shopifyGatewaySecret()
        );
        $this->restContext->iSendARequestTo(
            'POST',
            '/connect/shopify/compliance',
            new PyStringNode([$payload], 0)
        );
    }

    #[When('I send a Shopify compliance request with topic :topic and a bad secret and body:')]
    public function iSendShopifyComplianceRequestWithBadSecret(string $topic, PyStringNode $body): void
    {
        $payload = json_encode([
            'topic'   => $topic,
            'payload' => json_decode($body->getRaw(), true),
        ]);

        $this->restContext->iAddHeaderEqualTo('Content-Type', 'application/json');
        $this->restContext->iAddHeaderEqualTo('Authorization', 'Bearer not-the-secret');
        $this->restContext->iSendARequestTo(
            'POST',
            '/connect/shopify/compliance',
            new PyStringNode([$payload], 0)
        );
    }

    #[Then('the dropoff address for Shopify order :shopifyOrderId should be redacted')]
    public function theDropoffAddressForShopifyOrderShouldBeRedacted(string $shopifyOrderId): void
    {
        $this->doctrine->getManager()->clear();

        $shopifyOrder = $this->doctrine->getRepository(ShopifyOrder::class)
            ->findOneBy(['shopifyOrderId' => $shopifyOrderId]);

        Assert::assertNotNull($shopifyOrder, "No ShopifyOrder found for id {$shopifyOrderId}");

        $address = $shopifyOrder->getDelivery()->getDropoff()->getAddress();

        Assert::assertSame('[redacted]', $address->getContactName());
        Assert::assertSame('', $address->getStreetAddress());
        Assert::assertNull($address->getTelephone());
    }

    #[Then('the dropoff address for Shopify order :shopifyOrderId should not be redacted')]
    public function theDropoffAddressForShopifyOrderShouldNotBeRedacted(string $shopifyOrderId): void
    {
        $this->doctrine->getManager()->clear();

        $shopifyOrder = $this->doctrine->getRepository(ShopifyOrder::class)
            ->findOneBy(['shopifyOrderId' => $shopifyOrderId]);

        Assert::assertNotNull($shopifyOrder, "No ShopifyOrder found for id {$shopifyOrderId}");

        $address = $shopifyOrder->getDelivery()->getDropoff()->getAddress();

        Assert::assertNotSame('[redacted]', $address->getContactName());
    }

    #[Then('no Shopify shop should exist for domain :shopDomain')]
    public function noShopifyShopShouldExistForDomain(string $shopDomain): void
    {
        $this->doctrine->getManager()->clear();

        $shop = $this->doctrine->getRepository(ShopifyShop::class)
            ->findOneBy(['shopDomain' => $shopDomain]);

        Assert::assertNull($shop, "ShopifyShop still exists for {$shopDomain}");
    }

    #[Then('the deliveries should not have been deleted')]
    public function theDeliveriesShouldNotHaveBeenDeleted(): void
    {
        $this->doctrine->getManager()->clear();

        // shop/redact removes the ShopifyOrder link and the shop record, but a
        // cooperative keeps its operational history — the Delivery survives.
        $deliveries = $this->doctrine->getRepository(Delivery::class)->findAll();

        Assert::assertNotEmpty($deliveries, 'All deliveries were deleted');
    }

    #[Then('no delivery should have been created for Shopify order :shopifyOrderId')]
    public function noDeliveryShouldHaveBeenCreatedForShopifyOrder(string $shopifyOrderId): void
    {
        $shopifyOrder = $this->doctrine->getRepository(ShopifyOrder::class)
            ->findOneBy(['shopifyOrderId' => $shopifyOrderId]);

        Assert::assertNull($shopifyOrder, "A ShopifyOrder was created for id {$shopifyOrderId}");
    }

    #[Then('the delivery dropoff should be after :datetime')]
    public function theDeliveryDropoffShouldBeAfter(string $datetime): void
    {
        // The last created delivery — fine for single-scenario use
        $deliveries = $this->doctrine->getRepository(Delivery::class)->findBy([], ['id' => 'DESC'], 1);
        Assert::assertNotEmpty($deliveries, 'No deliveries found');
        $after = $deliveries[0]->getDropoff()->getAfter();
        Assert::assertNotNull($after);
        Assert::assertGreaterThanOrEqual(
            new \DateTime($datetime),
            $after,
            "Dropoff after {$after->format('Y-m-d H:i:s')} is not >= {$datetime}"
        );
    }

    #[Then('the delivery dropoff should be before :datetime')]
    public function theDeliveryDropoffShouldBeBefore(string $datetime): void
    {
        $deliveries = $this->doctrine->getRepository(Delivery::class)->findBy([], ['id' => 'DESC'], 1);
        Assert::assertNotEmpty($deliveries, 'No deliveries found');
        $before = $deliveries[0]->getDropoff()->getBefore();
        Assert::assertNotNull($before);
        Assert::assertLessThanOrEqual(
            new \DateTime($datetime),
            $before,
            "Dropoff before {$before->format('Y-m-d H:i:s')} is not <= {$datetime}"
        );
    }

    #[Then('the delivery for Shopify order :shopifyOrderId should be cancelled')]
    public function theDeliveryForShopifyOrderShouldBeCancelled(string $shopifyOrderId): void
    {
        // The webhook was handled in a separate request; without clearing, the
        // identity map here still holds the pre-cancellation task states.
        $this->doctrine->getManager()->clear();

        $shopifyOrder = $this->doctrine->getRepository(ShopifyOrder::class)
            ->findOneBy(['shopifyOrderId' => $shopifyOrderId]);

        Assert::assertNotNull($shopifyOrder, "No ShopifyOrder found for id {$shopifyOrderId}");

        $delivery = $shopifyOrder->getDelivery();
        Assert::assertNotNull($delivery);

        foreach ($delivery->getTasks() as $task) {
            Assert::assertTrue($task->isCancelled(), "Task {$task->getId()} is not cancelled");
        }
    }

    #[BeforeScenario]
    public function resetZeltyIntegration(): void
    {
        TestZeltyTaxesMapper::setStaticTaxCategoryMap([]);
    }

    #[Given('the Zelty taxes API will return:')]
    public function theZeltyTaxesApiWillReturn(PyStringNode $string): void
    {
        // Use a non-empty sentinel so importTaxes() skips the real HTTP call.
        // Products fall back to defaultTaxCategory; tests verify the HTTP response only.
        TestZeltyTaxesMapper::setStaticTaxCategoryMap(['_loaded' => null]);
    }

    #[Given('the store with name :storeName is a contractor of :baseUrl')]
    public function createContractor(string $storeName, string $baseUrl): void
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        $contractor = new Contractor();
        $contractor->setStore($store);
        $contractor->setBaseUrl($baseUrl);
        $contractor->setEventSecret('event-secret');

        $this->entityManager->persist($contractor);
        $this->entityManager->flush();
    }

    #[Given('the contractor of the store :storeName accepts the postal codes :postalCodes automatically')]
    public function addContractorAcceptanceRule(string $storeName, string $postalCodes): void
    {
        $rule = new AcceptanceRule();
        $rule->setPostalCodes(array_map('trim', explode(',', $postalCodes)));

        $this->findContractor($storeName)->addAcceptanceRule($rule);

        $this->entityManager->flush();
    }

    #[Given('the contractor of the store :storeName is closed on ISO weekday :weekday')]
    public function closeContractorOnWeekday(string $storeName, int $weekday): void
    {
        $contractor = $this->findContractor($storeName);
        $contractor->setClosedWeekdays([...$contractor->getClosedWeekdays(), $weekday]);

        $this->entityManager->flush();
    }

    #[Then('the subcontract request :remoteId has a delivery with an order total of :total')]
    public function assertSubcontractRequestOrderTotal(string $remoteId, int $total): void
    {
        $this->entityManager->clear();

        /** @var ?SubcontractRequest $request */
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['remoteId' => $remoteId]);

        Assert::assertNotNull($request);
        Assert::assertNotNull($request->getDelivery());
        Assert::assertSame($total, $request->getDelivery()->getOrder()->getTotal());
    }

    #[Then('the subcontract request :remoteId has a delivery for order :orderNumber with the reference :reference')]
    public function assertSubcontractRequestReferences(string $remoteId, string $orderNumber, string $reference): void
    {
        $this->entityManager->clear();

        /** @var ?SubcontractRequest $request */
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['remoteId' => $remoteId]);

        Assert::assertSame($reference, $request->getDelivery()->getExternalReference());
        Assert::assertSame($orderNumber, $request->getDelivery()->getMetadata()[SubcontractRequest::DELIVERY_ORDER_NUMBER_METADATA] ?? null);
    }

    #[Then('scanning :barcode finds the dropoff of the subcontract request :remoteId')]
    public function assertScanFindsSubcontractRequestDropoff(string $barcode, string $remoteId): void
    {
        $this->entityManager->clear();

        /** @var ?SubcontractRequest $request */
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['remoteId' => $remoteId]);
        $task = $this->entityManager->getRepository(Task::class)->findByBarcode($barcode);

        Assert::assertNotNull($task);
        Assert::assertSame($request->getDelivery()->getDropoff()->getId(), $task->getId());
    }

    #[Given('the pickup of the subcontract request :remoteId is done')]
    public function markSubcontractRequestPickupDone(string $remoteId): void
    {
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['remoteId' => $remoteId]);

        $request->getDelivery()->getPickup()->setStatus(Task::STATUS_DONE);

        $this->entityManager->flush();
    }

    #[Then('the tasks of the subcontract request :remoteId should have status :status')]
    public function assertSubcontractRequestTasksStatus(string $remoteId, string $status): void
    {
        $this->entityManager->clear();

        /** @var ?SubcontractRequest $request */
        $request = $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['remoteId' => $remoteId]);

        Assert::assertNotNull($request?->getDelivery());
        foreach ($request->getDelivery()->getTasks() as $task) {
            Assert::assertSame($status, $task->getStatus());
        }
    }

    #[Given('the subcontractor :name failed the pickup of the delivery :id')]
    public function failDeliveryAtSubcontractor(string $name, int $id): void
    {
        $delivery = $this->entityManager->getRepository(Delivery::class)->find($id);

        $subcontract = Subcontract::create(
            $this->entityManager->getRepository(Subcontractor::class)->findOneBy(['name' => $name]),
            $delivery,
            array_values($delivery->getTasks()),
            800,
            ['a.coopcycle.org'],
            new \DateTimeImmutable('+1 hour')
        );
        $subcontract->received(63);
        $subcontract->accept(new \DateTimeImmutable());
        $subcontract->fail();
        $delivery->getPickup()->setStatus(Task::STATUS_FAILED);

        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();
    }

    #[Then('the delivery :id should be done again by the delivery :retryId')]
    public function assertDeliveryRetried(int $id, int $retryId): void
    {
        $this->entityManager->clear();

        $repository = $this->entityManager->getRepository(Delivery::class);
        $failed = $repository->find($id);
        $retry = $repository->find($retryId);

        Assert::assertSame($retryId, DeliveryRetrier::getRetryId($failed));
        Assert::assertSame(Task::STATUS_FAILED, $failed->getPickup()->getStatus());
        Assert::assertSame(Task::STATUS_CANCELLED, $failed->getDropoff()->getStatus());

        Assert::assertSame($id, $retry->getMetadata()[DeliveryRetrier::RETRY_OF_METADATA]);
        Assert::assertSame(Task::STATUS_TODO, $retry->getDropoff()->getStatus());
        Assert::assertNotSame($failed->getOrder(), $retry->getOrder());
    }

    #[Then('scanning the dropoff label of the delivery :id finds the dropoff of the delivery :retryId')]
    public function assertScanFindsDropoff(int $id, int $retryId): void
    {
        $this->entityManager->clear();

        $repository = $this->entityManager->getRepository(Delivery::class);
        $label = BarcodeUtils::getRawBarcodeFromTask($repository->find($id)->getDropoff());
        $task = $this->entityManager->getRepository(Task::class)->findByBarcode($label);

        Assert::assertSame($repository->find($retryId)->getDropoff()->getId(), $task->getId());
    }

    private function findContractor(string $storeName): Contractor
    {
        $store = $this->doctrine->getRepository(Store::class)->findOneByName($storeName);

        return $this->entityManager->getRepository(Contractor::class)->findOneBy(['store' => $store]);
    }
}
