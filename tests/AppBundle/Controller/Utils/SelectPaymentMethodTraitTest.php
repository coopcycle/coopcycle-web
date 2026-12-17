<?php

namespace Tests\AppBundle\Controller\Utils;

use AppBundle\Controller\Utils\SelectPaymentMethodTrait;
use AppBundle\Service\GiftCard\GiftCardManager;
use AppBundle\Entity\Sylius\Order;
use Doctrine\Common\Collections\ArrayCollection;
use AppBundle\Sylius\Payment\Context as PaymentContext;
use Doctrine\ORM\EntityManagerInterface;
use Hashids\Hashids;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Order\Processor\OrderProcessorInterface;
use Sylius\Component\Payment\Model\PaymentMethod;
use Sylius\Component\Payment\Repository\PaymentMethodRepositoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * The checkout form no longer offers a meal voucher once a gift card is on
 * the order, but this endpoint is reachable on its own: a tab opened before
 * the card was applied still posts the old choice. Letting it through
 * re-splits the order without the gift card, which bills the customer in
 * full for something they had already paid for.
 */
class SelectPaymentMethodTraitTest extends TestCase
{
    private function select(string $code, bool $hasGiftCard): JsonResponse
    {
        $method = new PaymentMethod();
        $method->setCode($code);
        $method->setEnabled(true);

        // findOneByCode() is magic on the Sylius repository, so it cannot be
        // stubbed -- same anonymous class as OrderPaymentProcessorTest uses.
        $repository = new class($method) implements PaymentMethodRepositoryInterface {
            public function __construct(private PaymentMethod $method) {}
            public function findOneByCode($code) { return $this->method; }
            public function findByName(string $name, string $locale): array { return []; }
            public function countByGatewayFactoryName(string $factoryName): int { return 0; }
            public function add(object $resource): void {}
            public function remove(object $resource): void {}
            public function find($id) { return null; }
            public function findAll(): array { return []; }
            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array { return []; }
            public function findOneBy(array $criteria) { return null; }
            public function createPaginator(array $criteria = [], array $sorting = []): iterable { return []; }
            public function getClassName(): string { return PaymentMethod::class; }
        };

        // The concrete class: supportsCashOnDelivery() is not on OrderInterface.
        $order = $this->createMock(Order::class);
        $order->method('supportsCashOnDelivery')->willReturn(false);
        $order->method('getPayments')->willReturn(new ArrayCollection());

        $giftCardManager = $this->createMock(GiftCardManager::class);
        $giftCardManager->method('isApplied')->willReturn($hasGiftCard);

        $controller = new class {
            use SelectPaymentMethodTrait;

            public function select(...$args): JsonResponse
            {
                return $this->selectPaymentMethodForOrder(...$args);
            }
        };

        return $controller->select(
            $order,
            new Request([], [], [], [], [], [], json_encode(['method' => strtolower($code)])),
            $repository,
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(NormalizerInterface::class),
            $this->createMock(PaymentContext::class),
            $this->createMock(OrderProcessorInterface::class),
            $giftCardManager,
            new Hashids('salt', 8)
        );
    }

    public function testAMealVoucherIsRefusedWhileAGiftCardIsApplied(): void
    {
        $response = $this->select('EDENRED', hasGiftCard: true);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringContainsString('gift card', $response->getContent());
    }

    public function testEveryMealVoucherIsRefused(): void
    {
        foreach (['EDENRED', 'CONECS', 'SWILE', 'RESTOFLASH'] as $code) {
            $this->assertSame(400, $this->select($code, hasGiftCard: true)->getStatusCode(), $code);
        }
    }

    /**
     * The boundary: a card payment alongside a gift card is the ordinary
     * split, and must still go through.
     */
    public function testACardIsStillAcceptedWithAGiftCardApplied(): void
    {
        $this->assertSame(200, $this->select('CARD', hasGiftCard: true)->getStatusCode());
    }

    public function testAMealVoucherIsAcceptedWithoutAGiftCard(): void
    {
        $this->assertSame(200, $this->select('EDENRED', hasGiftCard: false)->getStatusCode());
    }
}
