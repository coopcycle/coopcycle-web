<?php

namespace Tests\AppBundle\Service;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\User;
use AppBundle\Service\CustomerMerger;
use AppBundle\Sylius\Order\OrderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The regression that matters here is the one the mapping invites: "orders"
 * is mapped with cascade-all, so a merge written through the ORM would
 * delete the guest's orders -- exactly the data the feature exists to save.
 */
class CustomerMergerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private UserManagerInterface $userManager;
    private CustomerMerger $customerMerger;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->userManager = self::getContainer()->get('AppBundle\Security\UserManager');
        $this->customerMerger = self::getContainer()->get(CustomerMerger::class);

        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->rollback();
        }

        parent::tearDown();
    }

    public function testGuestOrdersAreAttachedToTheAccountAndSurviveTheMerge(): void
    {
        $user = $this->createUser('owner@example.org');
        $accountOrder = $this->createOrder($user->getCustomer());

        $guest = $this->createGuestCustomer('guest@example.org');
        $guestOrderOne = $this->createOrder($guest);
        $guestOrderTwo = $this->createOrder($guest);

        $this->entityManager->flush();

        $accountCustomerId = $user->getCustomer()->getId();
        $orderIds = [$accountOrder->getId(), $guestOrderOne->getId(), $guestOrderTwo->getId()];

        $this->customerMerger->merge($user->getCustomer(), $guest);

        // Read back through SQL: the entity manager still holds the pre-merge
        // graph, which is precisely why the controller clears it.
        $owners = $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT customer_id FROM sylius_order WHERE id IN (?, ?, ?)',
            $orderIds
        );

        $this->assertCount(3, $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT id FROM sylius_order WHERE id IN (?, ?, ?)', $orderIds
        ), 'the guest orders must still exist');

        $this->assertSame([$accountCustomerId], array_map('intval', $owners));
    }

    public function testTheGuestRowIsDeleted(): void
    {
        $user = $this->createUser('owner2@example.org');
        $guest = $this->createGuestCustomer('guest2@example.org');
        $this->entityManager->flush();

        $guestId = $guest->getId();

        $this->customerMerger->merge($user->getCustomer(), $guest);

        $this->assertFalse((bool) $this->entityManager->getConnection()->fetchOne(
            'SELECT 1 FROM sylius_customer WHERE id = ?', [$guestId]
        ));
    }

    public function testTheEmailCanBeChangedOnceTheGuestRowIsGone(): void
    {
        $user = $this->createUser('owner3@example.org');
        $guest = $this->createGuestCustomer('guest3@example.org');
        $this->entityManager->flush();

        $userId = $user->getId();

        // The whole point of the ordering: with the guest row still present
        // this flush would die on sylius_customer's unique index.
        $this->customerMerger->merge($user->getCustomer(), $guest);
        $this->entityManager->clear();

        $reloaded = $this->entityManager->getRepository(User::class)->find($userId);
        $reloaded->setEmail('guest3@example.org');
        $this->userManager->updateUser($reloaded);

        $this->entityManager->clear();

        $again = $this->entityManager->getRepository(User::class)->find($userId);
        $this->assertSame('guest3@example.org', $again->getEmail());
        $this->assertSame('guest3@example.org', $again->getCustomer()->getEmail());
        $this->assertSame('guest3@example.org', $again->getCustomer()->getEmailCanonical());
    }

    public function testTheAccountKeepsItsOwnDetailsButInheritsTheBlankOnes(): void
    {
        $user = $this->createUser('owner4@example.org');
        $user->getCustomer()->setPhoneNumber('+33600000001');
        $user->getCustomer()->setFullName('');

        $guest = $this->createGuestCustomer('guest4@example.org');
        $guest->setPhoneNumber('+33600000002');
        $guest->setFirstName('Marie');
        $guest->setLastName('Dupont');

        $this->entityManager->flush();

        $customerId = $user->getCustomer()->getId();

        $this->customerMerger->merge($user->getCustomer(), $guest);
        $this->entityManager->clear();

        $merged = $this->entityManager->getRepository(Customer::class)->find($customerId);

        $this->assertSame('+33600000001', $merged->getPhoneNumber(), 'the account keeps its own phone number');
        $this->assertSame('Marie', $merged->getFirstName(), 'but takes a name it never had');
        $this->assertSame('Dupont', $merged->getLastName(), 'and takes it whole');
    }

    /**
     * Customer::setFullName() stores the whole name in first_name and blanks
     * last_name, so the two are not independent fields. Filling only the
     * empty half would splice two people together -- "Alexandre Segura"
     * (the account) + "Dupont" (the guest).
     */
    public function testTheNameIsNeverSplicedTogetherFromBothRows(): void
    {
        $user = $this->createUser('owner10@example.org');
        $user->getCustomer()->setFullName('Alexandre Segura');

        $guest = $this->createGuestCustomer('guest10@example.org');
        $guest->setFirstName('Marie');
        $guest->setLastName('Dupont');

        $this->entityManager->flush();

        $customerId = $user->getCustomer()->getId();

        $this->customerMerger->merge($user->getCustomer(), $guest);
        $this->entityManager->clear();

        $merged = $this->entityManager->getRepository(Customer::class)->find($customerId);

        $this->assertSame('Alexandre Segura', $merged->getFirstName());
        $this->assertSame('', $merged->getLastName(), 'the guest surname must not be grafted on');
    }

    public function testNewsletterConsentIsNeverGrantedByMerging(): void
    {
        $user = $this->createUser('owner5@example.org');
        $user->getCustomer()->setSubscribedToNewsletter(false);

        $guest = $this->createGuestCustomer('guest5@example.org');
        $guest->setSubscribedToNewsletter(true);

        $this->entityManager->flush();

        $customerId = $user->getCustomer()->getId();

        $this->customerMerger->merge($user->getCustomer(), $guest);
        $this->entityManager->clear();

        $merged = $this->entityManager->getRepository(Customer::class)->find($customerId);

        $this->assertFalse($merged->isSubscribedToNewsletter());
    }

    public function testAddressesAreCarriedOver(): void
    {
        $user = $this->createUser('owner6@example.org');

        $guest = $this->createGuestCustomer('guest6@example.org');
        $address = new Address();
        $address->setStreetAddress('1 rue de la Paix, Paris');
        $address->setGeo(new GeoCoordinates(48.855, 2.352));
        $guest->addAddress($address);

        $this->entityManager->persist($address);
        $this->entityManager->flush();

        $customerId = $user->getCustomer()->getId();
        $addressId = $address->getId();

        $this->customerMerger->merge($user->getCustomer(), $guest);

        $this->assertTrue((bool) $this->entityManager->getConnection()->fetchOne(
            'SELECT 1 FROM sylius_customer_address WHERE customer_id = ? AND address_id = ?',
            [$customerId, $addressId]
        ));
    }

    public function testMergingACustomerIntoItselfIsRefused(): void
    {
        $user = $this->createUser('owner7@example.org');
        $this->entityManager->flush();

        $this->expectException(\InvalidArgumentException::class);

        $this->customerMerger->merge($user->getCustomer(), $user->getCustomer());
    }

    public function testMergingARealAccountIsRefused(): void
    {
        $user = $this->createUser('owner8@example.org');
        $other = $this->createUser('owner9@example.org');
        $this->entityManager->flush();

        $this->expectException(\InvalidArgumentException::class);

        $this->customerMerger->merge($user->getCustomer(), $other->getCustomer());
    }

    // Auxiliary functions

    private function createUser(string $email): User
    {
        /** @var User $user */
        $user = $this->userManager->createUser();

        $user->setUsername(explode('@', $email)[0]);
        $user->setPassword('somePassword');
        $user->setEmail($email);

        $this->userManager->updateUser($user, false);
        $this->entityManager->persist($user);

        return $user;
    }

    private function createGuestCustomer(string $email): Customer
    {
        $customer = new Customer();
        $customer->setEmail($email);
        $customer->setEmailCanonical($email);

        $this->entityManager->persist($customer);

        return $customer;
    }

    private function createOrder(Customer $customer): Order
    {
        $order = new Order();
        $order->setCustomer($customer);
        $order->setState(OrderInterface::STATE_NEW);

        $this->entityManager->persist($order);

        return $order;
    }
}
