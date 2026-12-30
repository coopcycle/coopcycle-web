<?php

namespace Tests\AppBundle\Controller;

use AppBundle\Entity\GiftCard\GiftCard;
use AppBundle\Service\GiftCard\GiftCardIssuer;
use AppBundle\Service\SettingsManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Buying a gift card, from the outside.
 *
 * These are mostly the refusals, because the refusals are the feature. A
 * gift card is a bearer instrument: whoever reads the code can spend the
 * money. Nothing a stranger can guess -- least of all the row's id -- may
 * ever be enough to reach the page that shows one.
 */
class GiftCardControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private GiftCardIssuer $giftCardIssuer;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->giftCardIssuer = static::getContainer()->get(GiftCardIssuer::class);

        // The runtime gate defaults to off, and every route here is behind it.
        $settingsManager = static::getContainer()->get(SettingsManager::class);
        $settingsManager->set('gift_cards_active', '1');
        $settingsManager->flush();
    }

    protected function tearDown(): void
    {
        $this->entityManager->clear();

        foreach ($this->entityManager->getRepository(GiftCard::class)->findAll() as $giftCard) {
            $this->entityManager->remove($giftCard);
        }

        $this->entityManager->flush();

        $settingsManager = static::getContainer()->get(SettingsManager::class);
        $settingsManager->delete('gift_cards_active');
        $settingsManager->flush();

        parent::tearDown();
    }

    private function createPaidCard(): GiftCard
    {
        $giftCard = $this->giftCardIssuer->createPending(
            5000, 'EUR', null, 'buyer@coopcycle.org'
        );

        $this->giftCardIssuer->issue($giftCard, 'ch_test_'.uniqid(), 5000);

        return $giftCard;
    }

    public function testTheConfirmationPageShowsTheCodeToWhoeverHasTheToken()
    {
        $giftCard = $this->createPaidCard();

        $this->client->request('GET', '/gift-cards/confirmation/'.$giftCard->getPurchaseToken());

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString(
            substr($giftCard->getCode(), 0, 4),
            $this->client->getResponse()->getContent()
        );
    }

    public function testAStrangerCannotReachTheConfirmationPageByGuessing()
    {
        $this->createPaidCard();

        // A well-formed token that belongs to nobody.
        $this->client->request('GET', '/gift-cards/confirmation/'.bin2hex(random_bytes(32)));
        $this->assertResponseStatusCodeSame(404);

        // And the shape the URL used to have, when it was the row's id put
        // through hashids. Anything short of a real token is not a URL.
        $this->client->request('GET', '/gift-cards/confirmation/g01RzjwPbJ4q');
        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * The hole reported as 3012: confirm took a gift card id, so anyone
     * could count 1, 2, 3, have a paid card confirmed for them, and be
     * handed the URL that prints its code.
     */
    public function testConfirmRefusesAGiftCardId()
    {
        $giftCard = $this->createPaidCard();

        $this->client->request('POST', '/gift-cards/purchase/confirm', [
            'giftCardId' => $giftCard->getId(),
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testConfirmRefusesATokenThatIsNotTheBuyersOwn()
    {
        $this->createPaidCard();

        $this->client->request('POST', '/gift-cards/purchase/confirm', [
            'purchaseToken' => bin2hex(random_bytes(32)),
        ]);
        $this->assertResponseStatusCodeSame(404);

        // An empty submission must not match the granted cards, whose token
        // is null.
        $this->client->request('POST', '/gift-cards/purchase/confirm', [
            'purchaseToken' => '',
        ]);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/gift-cards/purchase/confirm');
        $this->assertResponseStatusCodeSame(404);
    }
}
