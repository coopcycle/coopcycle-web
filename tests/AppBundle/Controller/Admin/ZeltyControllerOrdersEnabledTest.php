<?php

namespace Tests\AppBundle\Controller\Admin;

use AppBundle\Controller\Admin\ZeltyController;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyConnectService;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * The gate on turning the Zelty order push on.
 *
 * Without a delivery fee dish Zelty recognises, every order from the shop is
 * refused — and because the push runs in a worker, nobody finds out. These
 * cover the refusals and their codes, which is what the admin UI reads to say
 * what to fix.
 */
class ZeltyControllerOrdersEnabledTest extends TestCase
{
    private ZeltyDeliveryFeeDish&\PHPUnit\Framework\MockObject\MockObject $deliveryFeeDish;

    private EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject $entityManager;

    private ZeltyController $controller;

    protected function setUp(): void
    {
        $this->deliveryFeeDish = $this->createMock(ZeltyDeliveryFeeDish::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $this->controller = new ZeltyController(
            $this->createMock(ZeltyClient::class),
            $this->createMock(ZeltyConnectService::class),
            $this->entityManager,
            $this->deliveryFeeDish
        );

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn($authorizationChecker);

        $this->controller->setContainer($container);
    }

    private function request(bool $enabled): Request
    {
        return new Request([], [], [], [], [], [], json_encode(['enabled' => $enabled]));
    }

    private static function connectedRestaurant(?int $dishId): LocalBusiness
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyApiKey('a-key');
        $restaurant->setZeltyDeliveryFeeDishId($dishId);

        return $restaurant;
    }

    public function testEnablingIsRefusedWithoutAnApiKey(): void
    {
        $restaurant = new LocalBusiness();

        $response = $this->controller->ordersEnabled($restaurant, $this->request(true));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['error' => 'missing_api_key'], json_decode($response->getContent(), true));
        $this->assertFalse($restaurant->isZeltyOrdersEnabled());
    }

    public function testEnablingIsRefusedWithoutADeliveryFeeDish(): void
    {
        $restaurant = self::connectedRestaurant(null);

        $response = $this->controller->ordersEnabled($restaurant, $this->request(true));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['error' => 'missing_delivery_fee_dish'], json_decode($response->getContent(), true));
        $this->assertFalse($restaurant->isZeltyOrdersEnabled());
    }

    public function testEnablingIsRefusedWhenZeltyDoesNotKnowTheDish(): void
    {
        $restaurant = self::connectedRestaurant(2216577);
        $this->deliveryFeeDish->method('exists')->willReturn(false);

        $response = $this->controller->ordersEnabled($restaurant, $this->request(true));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['error' => 'unknown_delivery_fee_dish'], json_decode($response->getContent(), true));
        $this->assertFalse($restaurant->isZeltyOrdersEnabled());
    }

    public function testZeltyBeingUnreachableIsNotTreatedAsAnInvalidDish(): void
    {
        $restaurant = self::connectedRestaurant(2190541);
        $this->deliveryFeeDish->method('exists')->willThrowException(
            new class('timeout') extends \RuntimeException implements ExceptionInterface {}
        );

        $response = $this->controller->ordersEnabled($restaurant, $this->request(true));

        $this->assertSame(502, $response->getStatusCode());
        $this->assertSame(['error' => 'zelty_unreachable'], json_decode($response->getContent(), true));
        $this->assertFalse($restaurant->isZeltyOrdersEnabled());
    }

    public function testEnablingSucceedsWithADishZeltyKnows(): void
    {
        $restaurant = self::connectedRestaurant(2190541);
        $this->deliveryFeeDish->method('exists')->willReturn(true);
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->controller->ordersEnabled($restaurant, $this->request(true));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['enabled' => true], json_decode($response->getContent(), true));
        $this->assertTrue($restaurant->isZeltyOrdersEnabled());
    }

    /**
     * Turning it off must never be gated: a shop whose dish has gone missing is
     * exactly the one an admin needs to take out of the flow.
     */
    public function testDisablingIsNeverGated(): void
    {
        $restaurant = self::connectedRestaurant(null);
        $restaurant->setZeltyOrdersEnabled(true);

        $this->deliveryFeeDish->expects($this->never())->method('exists');

        $response = $this->controller->ordersEnabled($restaurant, $this->request(false));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['enabled' => false], json_decode($response->getContent(), true));
        $this->assertFalse($restaurant->isZeltyOrdersEnabled());
    }
}
