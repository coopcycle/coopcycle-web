<?php

namespace Tests\AppBundle\Form\Restaurant;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Form\Restaurant\ZeltyType;
use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyConnectService;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The delivery fee dish id can be typed in by hand next to the picker, and an
 * id Zelty does not know makes it refuse every order the restaurant sends.
 */
class ZeltyTypeDeliveryFeeDishTest extends TestCase
{
    private ZeltyDeliveryFeeDish&\PHPUnit\Framework\MockObject\MockObject $deliveryFeeDish;

    protected function setUp(): void
    {
        $this->deliveryFeeDish = $this->createMock(ZeltyDeliveryFeeDish::class);
    }

    /**
     * Calls the POST_SUBMIT handler with the given submitted value, and hands
     * back the form so the caller can read the errors off it.
     */
    private function submit(LocalBusiness $restaurant, ?string $submitted): FormInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        // The real field is a HiddenType on a child form; only its submitted
        // data and the root's error bag matter here.
        $form = Forms::createFormFactory()
            ->createBuilder(FormType::class, null, ['data_class' => null])
            ->add('zeltyDeliveryFeeDishId', TextType::class, ['mapped' => false, 'required' => false])
            ->getForm();

        $form->submit(['zeltyDeliveryFeeDishId' => $submitted]);

        $type = new ZeltyType(
            $this->createMock(ZeltyConnectService::class),
            $this->createMock(ZeltyClient::class),
            $this->deliveryFeeDish,
            $translator
        );

        $method = new \ReflectionMethod($type, 'handleDeliveryFeeDishId');
        $method->setAccessible(true);
        $method->invoke($type, $form, $restaurant);

        return $form;
    }

    private static function errors(FormInterface $form): array
    {
        return array_map(fn($e) => $e->getMessage(), iterator_to_array($form->getErrors()));
    }

    private static function connectedRestaurant(?int $dishId, bool $ordersEnabled = false): LocalBusiness
    {
        $restaurant = new LocalBusiness();
        $restaurant->setZeltyApiKey('a-key');
        $restaurant->setZeltyDeliveryFeeDishId($dishId);
        $restaurant->setZeltyOrdersEnabled($ordersEnabled);

        return $restaurant;
    }

    public function testADishZeltyKnowsIsStored(): void
    {
        $restaurant = self::connectedRestaurant(null);
        $this->deliveryFeeDish->method('exists')->willReturn(true);

        $form = $this->submit($restaurant, '2190541');

        $this->assertSame(2190541, $restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame([], self::errors($form));
    }

    public function testADishZeltyDoesNotKnowIsRefusedAndTheOldOneKept(): void
    {
        $restaurant = self::connectedRestaurant(2190541);
        $this->deliveryFeeDish->method('exists')->willReturn(false);

        $form = $this->submit($restaurant, '2216577');

        $this->assertSame(2190541, $restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame(['restaurant.form.zelty_delivery_fee_dish.unknown'], self::errors($form));
    }

    public function testAnUnchangedIdIsNotCheckedAgainstZelty(): void
    {
        $restaurant = self::connectedRestaurant(2190541);
        $this->deliveryFeeDish->expects($this->never())->method('exists');

        $form = $this->submit($restaurant, '2190541');

        $this->assertSame(2190541, $restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame([], self::errors($form));
    }

    public function testClearingIsRefusedWhileOrdersArePushed(): void
    {
        $restaurant = self::connectedRestaurant(2190541, ordersEnabled: true);

        $form = $this->submit($restaurant, '');

        $this->assertSame(2190541, $restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame(
            ['restaurant.form.zelty_delivery_fee_dish.required_while_orders_enabled'],
            self::errors($form)
        );
    }

    public function testClearingIsAllowedWhenOrdersAreNotPushed(): void
    {
        $restaurant = self::connectedRestaurant(2190541, ordersEnabled: false);

        $form = $this->submit($restaurant, '');

        $this->assertNull($restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame([], self::errors($form));
    }

    /**
     * Zelty being down is not the admin's mistake — it must not block an edit
     * to something else on the restaurant form.
     */
    public function testZeltyBeingUnreachableLetsTheSaveThrough(): void
    {
        $restaurant = self::connectedRestaurant(null);
        $this->deliveryFeeDish->method('exists')->willThrowException(
            new class('timeout') extends \RuntimeException implements ExceptionInterface {}
        );

        $form = $this->submit($restaurant, '2190541');

        $this->assertSame(2190541, $restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame([], self::errors($form));
    }

    public function testWithoutAnApiKeyThereIsNothingToCheckAgainst(): void
    {
        $restaurant = new LocalBusiness();
        $this->deliveryFeeDish->expects($this->never())->method('exists');

        $form = $this->submit($restaurant, '2190541');

        $this->assertSame(2190541, $restaurant->getZeltyDeliveryFeeDishId());
        $this->assertSame([], self::errors($form));
    }
}
