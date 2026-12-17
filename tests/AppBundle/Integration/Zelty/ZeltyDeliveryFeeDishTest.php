<?php

namespace Tests\AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use AppBundle\Integration\Zelty\ZeltyClient;
use AppBundle\Integration\Zelty\ZeltyDeliveryFeeDish;
use AppBundle\Sylius\Taxation\TaxesHelper;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Taxation\Model\TaxRateInterface;

class ZeltyDeliveryFeeDishTest extends TestCase
{
    private ZeltyClient&\PHPUnit\Framework\MockObject\MockObject $zeltyClient;

    private TaxesHelper&\PHPUnit\Framework\MockObject\MockObject $taxesHelper;

    private ZeltyDeliveryFeeDish $deliveryFeeDish;

    protected function setUp(): void
    {
        $this->zeltyClient = $this->createMock(ZeltyClient::class);
        $this->taxesHelper = $this->createMock(TaxesHelper::class);

        $this->deliveryFeeDish = new ZeltyDeliveryFeeDish(
            $this->zeltyClient,
            $this->taxesHelper,
            new NullLogger()
        );
    }

    private function givenServiceTaxRate(?float $amount): void
    {
        if ($amount === null) {
            $this->taxesHelper->method('getServiceTaxRate')->willReturn(null);

            return;
        }

        $rate = $this->createMock(TaxRateInterface::class);
        $rate->method('getAmount')->willReturn($amount);

        $this->taxesHelper->method('getServiceTaxRate')->willReturn($rate);
    }

    public function testCreatesTheDishAtTheServiceTaxRateAndStoresItsId(): void
    {
        // Zelty expects VAT as an integer, where 1000 = 10%.
        $this->givenServiceTaxRate(0.10);

        $this->zeltyClient->expects($this->once())
            ->method('createDish')
            ->with([
                'name'         => 'Frais de livraison',
                'price'        => 0,
                'tax'          => 1000,
                'tax_takeaway' => 1000,
                'tax_delivery' => 1000,
            ])
            ->willReturn(['id' => 2216577, 'name' => 'Frais de livraison']);

        $restaurant = new LocalBusiness();

        $this->assertSame(2216577, $this->deliveryFeeDish->create($restaurant));
        $this->assertSame(2216577, $restaurant->getZeltyDeliveryFeeDishId());
    }

    public function testAnInstanceWithNoServiceTaxRateCreatesTheDishUntaxed(): void
    {
        $this->givenServiceTaxRate(null);

        $this->zeltyClient->expects($this->once())
            ->method('createDish')
            ->with($this->callback(fn(array $f) => $f['tax'] === 0))
            ->willReturn(['id' => 1, 'name' => 'Frais de livraison']);

        $this->deliveryFeeDish->create(new LocalBusiness());
    }

    public function testCreateRefusesAnAnswerWithNoDishId(): void
    {
        $this->givenServiceTaxRate(0.10);
        $this->zeltyClient->method('createDish')->willReturn([]);

        $restaurant = new LocalBusiness();
        $restaurant->setZeltyDeliveryFeeDishId(42);

        $this->expectException(\RuntimeException::class);

        try {
            $this->deliveryFeeDish->create($restaurant);
        } finally {
            // The old id is still the only one we know works.
            $this->assertSame(42, $restaurant->getZeltyDeliveryFeeDishId());
        }
    }

    public function testExistsFindsTheConfiguredDishInZeltysList(): void
    {
        $this->zeltyClient->method('getDishes')->willReturn([
            ['id' => 2190541, 'name' => 'Frais de livraison'],
            ['id' => 1712393, 'name' => 'Burger'],
        ]);

        $restaurant = new LocalBusiness();
        $restaurant->setZeltyDeliveryFeeDishId(2190541);

        $this->assertTrue($this->deliveryFeeDish->exists($restaurant));
    }

    public function testExistsIsFalseForADishZeltyNoLongerHolds(): void
    {
        $this->zeltyClient->method('getDishes')->willReturn([
            ['id' => 1712393, 'name' => 'Burger'],
        ]);

        $restaurant = new LocalBusiness();
        $restaurant->setZeltyDeliveryFeeDishId(2216577);

        $this->assertFalse($this->deliveryFeeDish->exists($restaurant));
    }

    public function testExistsIsFalseWhenNoDishIsConfiguredAtAll(): void
    {
        $this->zeltyClient->expects($this->never())->method('getDishes');

        $this->assertFalse($this->deliveryFeeDish->exists(new LocalBusiness()));
    }

    /**
     * Zelty returns dish ids as strings in some payloads and as integers in
     * others; a type-juggling comparison here would be a silent mismatch.
     */
    public function testExistsComparesIdsAcrossTypes(): void
    {
        $this->zeltyClient->method('getDishes')->willReturn([
            ['id' => '2190541', 'name' => 'Frais de livraison'],
        ]);

        $restaurant = new LocalBusiness();
        $restaurant->setZeltyDeliveryFeeDishId(2190541);

        $this->assertTrue($this->deliveryFeeDish->exists($restaurant));
    }
}
