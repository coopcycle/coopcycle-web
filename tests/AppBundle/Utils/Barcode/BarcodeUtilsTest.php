<?php

declare(strict_types=1);

namespace Tests\AppBundle\Utils\Barcode;

use AppBundle\Utils\Barcode\BarcodeUtils;
use PHPUnit\Framework\TestCase;

class BarcodeUtilsTest extends TestCase
{
    protected function tearDown(): void
    {
        BarcodeUtils::init('', '');
    }

    public function testOurLabelsCarryOurNumber(): void
    {
        BarcodeUtils::init('coopcycle', 'salt', 42);

        $barcode = BarcodeUtils::parse('676702A118076');

        $this->assertSame(42, $barcode->getInstance());
        $this->assertSame(1, $barcode->getEntityId());
        $this->assertTrue(BarcodeUtils::isOurs($barcode));
    }

    public function testTheNumberIsPrintedInHexadecimal(): void
    {
        BarcodeUtils::init('coopcycle', 'salt', 0xFFF);

        $barcode = BarcodeUtils::parse('6767FFF1258076');

        $this->assertSame(0xFFF, $barcode->getInstance());
        $this->assertSame(25, $barcode->getEntityId());
        $this->assertTrue(BarcodeUtils::isOurs($barcode));
        $this->assertSame(0xFFF, BarcodeUtils::parse('6767fff1258076')->getInstance());
    }

    public function testTheLabelOfAnotherInstanceIsNotOurs(): void
    {
        BarcodeUtils::init('coopcycle', 'salt', 42);

        $this->assertFalse(BarcodeUtils::isOurs(BarcodeUtils::parse('6767005118076')));
        $this->assertFalse(BarcodeUtils::isOurs(BarcodeUtils::parse('676700512P7U18076')));
    }

    public function testLabelsPrintedBeforeEachInstanceHadItsNumberAreStillOurs(): void
    {
        BarcodeUtils::init('coopcycle', 'salt', 42);

        $this->assertTrue(BarcodeUtils::isOurs(BarcodeUtils::parse('6767001118076')));
    }

    public function testACarrierLabelIsNotOurs(): void
    {
        BarcodeUtils::init('coopcycle', 'salt', 42);

        $this->assertFalse(BarcodeUtils::isOurs(BarcodeUtils::parse('DBS-0042')));
    }
}
