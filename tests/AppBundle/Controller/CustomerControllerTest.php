<?php

namespace Tests\AppBundle\Controller;

use AppBundle\Entity\Loyalty\LoyaltyPointsEntry;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Fixtures\DatabasePurger;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CustomerControllerTest extends WebTestCase
{
    private ?string $loyaltyEnabled;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loyaltyEnabled = $_ENV['LOYALTY_PROGRAM_ENABLED'] ?? null;
    }

    protected function tearDown(): void
    {
        if (null === $this->loyaltyEnabled) {
            unset($_ENV['LOYALTY_PROGRAM_ENABLED']);
        } else {
            $_ENV['LOYALTY_PROGRAM_ENABLED'] = $this->loyaltyEnabled;
        }

        parent::tearDown();
    }

    public function testShowsLoyaltyPointsBalanceWhenProgramIsEnabled()
    {
        $client = $this->createAdminClient('1');
        $customer = $this->createCustomerWithPoints([30, 12]);

        $crawler = $client->request('GET', sprintf('/admin/customers/%d', $customer->getId()));

        $this->assertResponseIsSuccessful();

        $tile = $crawler->filter('[data-loyalty-points-balance]');

        $this->assertCount(1, $tile);
        $this->assertStringContainsString('42', $tile->text());
    }

    public function testHidesLoyaltyPointsBalanceWhenProgramIsDisabled()
    {
        $client = $this->createAdminClient('0');
        $customer = $this->createCustomerWithPoints([30, 12]);

        $crawler = $client->request('GET', sprintf('/admin/customers/%d', $customer->getId()));

        $this->assertResponseIsSuccessful();

        $this->assertCount(0, $crawler->filter('[data-loyalty-points-balance]'));
    }

    public function testExposesLoyaltyPointsBalanceOnTheInsightsEndpoint()
    {
        $client = $this->createAdminClient('1');
        $customer = $this->createCustomerWithPoints([30, 12]);

        $client->request('GET', sprintf('/api/customers/%d/insights', $customer->getId()), [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseIsSuccessful();

        $data = json_decode($client->getResponse()->getContent(), true);

        $this->assertSame(42, $data['loyaltyPointsBalance']);
    }

    public function testInsightsEndpointOmitsTheBalanceWhenProgramIsDisabled()
    {
        $client = $this->createAdminClient('0');
        $customer = $this->createCustomerWithPoints([30, 12]);

        $client->request('GET', sprintf('/api/customers/%d/insights', $customer->getId()), [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseIsSuccessful();

        $data = json_decode($client->getResponse()->getContent(), true);

        $this->assertNull($data['loyaltyPointsBalance'] ?? null);
    }

    private function createAdminClient(string $loyaltyProgramEnabled): KernelBrowser
    {
        $_ENV['LOYALTY_PROGRAM_ENABLED'] = $loyaltyProgramEnabled;

        $client = static::createClient();

        $container = self::getContainer();

        $dbPurger = $container->get(DatabasePurger::class);
        $dbPurger->purge();
        $dbPurger->resetSequences();

        $container->get('fidry_alice_data_fixtures.loader.doctrine')->load([
            __DIR__.'/../../../fixtures/ORM/sylius_channels.yml',
        ]);

        $userManipulator = $container->get(UserManipulator::class);
        $userManipulator->create('admin', 'password123', 'admin@coopcycle.org', true, false);
        $userManipulator->addRole('admin', 'ROLE_ADMIN');

        $admin = $container->get(UserManagerInterface::class)->findUserByUsername('admin');

        $client->loginUser($admin, 'web');

        return $client;
    }

    /**
     * @param int[] $credits
     */
    private function createCustomerWithPoints(array $credits): Customer
    {
        /** @var EntityManagerInterface */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $customer = new Customer();
        $customer->setEmail('alice@example.org');
        $customer->setEmailCanonical('alice@example.org');
        $em->persist($customer);

        foreach ($credits as $amount) {
            $em->persist(LoyaltyPointsEntry::credit($customer, $amount, new \DateTime('+1 year')));
        }

        $em->flush();

        return $customer;
    }
}
