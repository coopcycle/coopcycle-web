<?php

namespace Tests\AppBundle\Controller\Admin;

use AppBundle\Entity\ApiApp;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Fixtures\DatabasePurger;
use AppBundle\Security\UserManager;
use AppBundle\Service\Subcontracting\ConnectionCode;
use Doctrine\ORM\EntityManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Two coops connect through the admin pages: the subcontractor adds the
 * contractor and gets a connection code, the contractor pastes it.
 * Both sides run on the same instance here.
 */
class SubcontractingControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();
        $this->suffix = uniqid();

        $container = self::getContainer();

        $dbPurger = $container->get(DatabasePurger::class);
        $dbPurger->purge();
        $dbPurger->resetSequences();

        $container->get('fidry_alice_data_fixtures.loader.doctrine')->load([
            __DIR__.'/../../../../fixtures/ORM/sylius_channels.yml',
        ]);
    }

    private function name(string $name): string
    {
        return sprintf('%s %s', $name, $this->suffix);
    }

    private function loginAsAdmin(): KernelBrowser
    {
        $userManager = self::getContainer()->get(UserManager::class);
        $admin = $userManager->createUser();
        $admin->setUsername('admin_' . $this->suffix);
        $admin->setEmail('admin_' . $this->suffix . '@example.com');
        $admin->setPlainPassword('irrelevant');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setEnabled(true);
        $userManager->updateUser($admin);

        $this->client->loginUser($admin, 'web');

        return $this->client;
    }

    /**
     * On B: adds A, making its store, and gives back the code shown.
     */
    private function addContractor(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/admin/subcontracting/contractors/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="contractor"]')->form();
        $form['contractor[storeName]'] = $this->name('Coop A');
        $form['contractor[baseUrl]'] = 'https://a.coopcycle.org';
        $client->submit($form);

        self::assertResponseRedirects();
        $crawler = $client->followRedirect();

        return trim($crawler->filter('[data-connection-code]')->text());
    }

    public function testTheCodeOfANewContractorConnectsTheSubcontractor(): void
    {
        $client = $this->loginAsAdmin();

        $code = $this->addContractor($client);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $store = $entityManager->getRepository(Store::class)->findOneBy(['name' => $this->name('Coop A')]);
        $this->assertNotNull($store, 'The store is made with the contractor');

        $contractor = $entityManager->getRepository(Contractor::class)->findOneBy(['store' => $store]);
        $this->assertSame('https://a.coopcycle.org', $contractor->getBaseUrl());

        $apiApp = $entityManager->getRepository(ApiApp::class)->findOneBy(['store' => $store]);
        $oauthClient = $apiApp->getOauth2Client();
        $this->assertTrue($oauthClient->isActive());
        $this->assertSame(['subcontracting'], array_map(fn ($scope) => (string) $scope, $oauthClient->getScopes()));
        $this->assertSame(['client_credentials'], array_map(fn ($grant) => (string) $grant, $oauthClient->getGrants()));

        $decoded = ConnectionCode::fromString($code);
        $this->assertSame($oauthClient->getIdentifier(), $decoded->clientId);
        $this->assertSame($oauthClient->getSecret(), $decoded->clientSecret);
        $this->assertSame($contractor->getEventSecret(), $decoded->eventSecret);

        // On A: the code is all it takes
        $crawler = $client->request('GET', '/admin/subcontracting/subcontractors/new');
        $form = $crawler->filter('form[name="subcontractor"]')->form();
        $form['subcontractor[name]'] = $this->name('Coop B');
        $form['subcontractor[connectionCode]'] = $code;
        $form['subcontractor[sharePercent]'] = '80';
        $client->submit($form);

        self::assertResponseRedirects();

        $entityManager->clear();
        $subcontractor = $entityManager->getRepository(Subcontractor::class)->findOneBy(['name' => $this->name('Coop B')]);
        $this->assertSame($decoded->baseUrl, $subcontractor->getBaseUrl());
        $this->assertSame($decoded->clientId, $subcontractor->getClientId());
        $this->assertSame($decoded->clientSecret, $subcontractor->getClientSecret());
        $this->assertSame($decoded->eventSecret, $subcontractor->getEventSecret());

        // Saved again without a code, it stays connected
        $crawler = $client->request('GET', sprintf('/admin/subcontracting/subcontractors/%d', $subcontractor->getId()));
        $form = $crawler->filter('form[name="subcontractor"]')->form();
        $form['subcontractor[sharePercent]'] = '70';
        $client->submit($form);

        self::assertResponseRedirects();
        $entityManager->clear();
        $subcontractor = $entityManager->getRepository(Subcontractor::class)->find($subcontractor->getId());
        $this->assertSame(70, $subcontractor->getSharePercent());
        $this->assertSame($decoded->clientSecret, $subcontractor->getClientSecret());
    }

    public function testAWrongCodeIsRefused(): void
    {
        $client = $this->loginAsAdmin();

        $crawler = $client->request('GET', '/admin/subcontracting/subcontractors/new');
        $form = $crawler->filter('form[name="subcontractor"]')->form();
        $form['subcontractor[name]'] = $this->name('Coop B');
        $form['subcontractor[connectionCode]'] = 'a client secret pasted alone';
        $form['subcontractor[sharePercent]'] = '80';
        $client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#subcontractor_connectionCode');
        // The app under test runs with COOPCYCLE_LOCALE=fr
        self::assertSelectorTextContains('form[name="subcontractor"]', 'code de connexion complet');

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->assertNull($entityManager->getRepository(Subcontractor::class)->findOneBy(['name' => $this->name('Coop B')]));
    }

    public function testAContractorNeedsAStore(): void
    {
        $client = $this->loginAsAdmin();

        $crawler = $client->request('GET', '/admin/subcontracting/contractors/new');
        $form = $crawler->filter('form[name="contractor"]')->form();
        $form['contractor[baseUrl]'] = 'https://a.coopcycle.org';
        $client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('form[name="contractor"]', 'nommez celle à créer');

        // Named, the store is only made once the rest of the form is right
        $crawler = $client->request('GET', '/admin/subcontracting/contractors/new');
        $form = $crawler->filter('form[name="contractor"]')->form();
        $form['contractor[storeName]'] = $this->name('Coop A');
        $form['contractor[baseUrl]'] = 'not an address';
        $client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#contractor_baseUrl');

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->assertNull($entityManager->getRepository(Store::class)->findOneBy(['name' => $this->name('Coop A')]));
    }

    public function testANewCodeStopsTheOldOne(): void
    {
        $client = $this->loginAsAdmin();

        $oldCode = ConnectionCode::fromString($this->addContractor($client));

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $store = $entityManager->getRepository(Store::class)->findOneBy(['name' => $this->name('Coop A')]);
        $contractor = $entityManager->getRepository(Contractor::class)->findOneBy(['store' => $store]);

        $crawler = $client->request('GET', sprintf('/admin/subcontracting/contractors/%d', $contractor->getId()));
        $client->submit($crawler->filter(sprintf('form[action$="/contractors/%d/renew"]', $contractor->getId()))->form());

        self::assertResponseRedirects();
        $crawler = $client->followRedirect();
        $newCode = ConnectionCode::fromString(trim($crawler->filter('[data-connection-code]')->text()));

        $this->assertNotSame($oldCode->clientId, $newCode->clientId);
        $this->assertNotSame($oldCode->eventSecret, $newCode->eventSecret);

        $entityManager->clear();
        $this->assertFalse($entityManager->find(Client::class, $oldCode->clientId)->isActive());
        $this->assertTrue($entityManager->find(Client::class, $newCode->clientId)->isActive());
    }

    public function testTheStoreMadeForAContractorGetsItsPricing(): void
    {
        $client = $this->loginAsAdmin();

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $pricingRuleSet = new PricingRuleSet();
        $pricingRuleSet->setName($this->name('Partners'));
        $entityManager->persist($pricingRuleSet);
        $entityManager->flush();

        $crawler = $client->request('GET', '/admin/subcontracting/contractors/new');
        $form = $crawler->filter('form[name="contractor"]')->form();
        $form['contractor[storeName]'] = $this->name('Coop A');
        $form['contractor[storePricingRuleSet]'] = (string) $pricingRuleSet->getId();
        $form['contractor[baseUrl]'] = 'https://a.coopcycle.org';
        $client->submit($form);

        self::assertResponseRedirects();
        $crawler = $client->followRedirect();
        $this->assertCount(0, $crawler->filter('.alert-warning'));

        $entityManager->clear();
        $store = $entityManager->getRepository(Store::class)->findOneBy(['name' => $this->name('Coop A')]);
        $this->assertSame($pricingRuleSet->getId(), $store->getPricingRuleSet()->getId());
    }

    public function testAStoreWithoutPricingIsPointedOut(): void
    {
        $client = $this->loginAsAdmin();

        $this->addContractor($client);

        $this->assertSelectorExists('.alert-warning');
    }

    public function testTheBoardOpensTheFormThatDoesAFailedDeliveryAgain(): void
    {
        $container = self::getContainer();

        $fixtures = __DIR__.'/../../../../fixtures/ORM/';
        $container->get('fidry_alice_data_fixtures.loader.doctrine')->load(
            array_map(fn(string $file): string => $fixtures.$file, [
                'settings_mandatory.yml',
                'sylius_channels.yml',
                'sylius_taxation.yml',
                'payment_methods.yml',
                'sylius_products.yml',
                'store_basic.yml',
                'package_delivery_order.yml',
                'subcontractors.yml',
            ]),
            $_SERVER
        );

        // Loading the fixtures removes the users
        $client = $this->loginAsAdmin();

        $entityManager = $container->get(EntityManagerInterface::class);
        $delivery = $entityManager->getRepository(Delivery::class)->findAll()[0];
        [$pickup, $dropoff] = $delivery->getTasks();

        // Nothing failed yet: the delivery is shown instead
        $client->request('GET', sprintf('/admin/subcontracting/tasks/%d/retry', $dropoff->getId()));
        self::assertResponseRedirects(sprintf('/admin/deliveries/%d', $delivery->getId()));

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $delivery = $entityManager->find(Delivery::class, $delivery->getId());
        $subcontract = Subcontract::create(
            $entityManager->getRepository(Subcontractor::class)->findOneBy(['name' => 'Coop B']),
            $delivery,
            $delivery->getTasks(),
            800,
            [],
            new \DateTimeImmutable('+1 hour')
        );
        $subcontract->received(63);
        $subcontract->accept(new \DateTimeImmutable());
        $subcontract->fail();
        $delivery->getPickup()->setStatus(Task::STATUS_DONE);
        $delivery->getDropoff()->setStatus(Task::STATUS_FAILED);
        $entityManager->persist($subcontract);
        $entityManager->flush();

        $client->request('GET', sprintf('/admin/subcontracting/tasks/%d/retry', $dropoff->getId()));
        self::assertResponseRedirects();
        $crawler = $client->followRedirect();
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('#delivery-form');
        $this->assertSame(sprintf('/api/deliveries/%d', $delivery->getId()), $form->attr('data-retry-of'));
        $tasks = json_decode($form->attr('data-form-data'), true)['tasks'];
        $this->assertSame(['PICKUP', 'DROPOFF'], array_column($tasks, 'type'));
        $this->assertStringContainsString($delivery->getOrder()->getNumber(), $crawler->filter('.alert-info, .alert-warning')->text());
    }
}
