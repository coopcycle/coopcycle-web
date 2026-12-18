<?php

declare(strict_types=1);

namespace Tests\AppBundle\EventSubscriber;

use AppBundle\EventSubscriber\BarcodeUtilsSubscriber;
use AppBundle\Utils\Barcode\BarcodeUtils;
use PHPUnit\Framework\TestCase;

class BarcodeUtilsSubscriberTest extends TestCase
{
    protected function setUp(): void
    {
        // Initialized once per process: start each test anew
        (new \ReflectionProperty(BarcodeUtilsSubscriber::class, 'initialized'))->setValue(null, false);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(BarcodeUtilsSubscriber::class, 'initialized'))->setValue(null, false);
        BarcodeUtils::init('', '');
    }

    public function testLabelsCarryTheNumberOfTheInstance(): void
    {
        // In hexadecimal, as printed in the labels
        (new BarcodeUtilsSubscriber('coopcycle', 'secret', '2A', true))->onConsoleCommand();

        $this->assertSame(0x2A, BarcodeUtils::getInstance());
    }

    public function testWithoutSubcontractingTheNumberIsOptional(): void
    {
        (new BarcodeUtilsSubscriber('coopcycle', 'secret', null, false))->onKernelRequest();

        $this->assertSame(BarcodeUtils::LEGACY_INSTANCE, BarcodeUtils::getInstance());
    }

    public function testSubcontractingNeedsANumber(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('BARCODE_INSTANCE_ID must be set');

        (new BarcodeUtilsSubscriber('coopcycle', 'secret', '', true))->onKernelRequest();
    }

    public function testSubcontractingCantUseTheNumberEveryInstancePrintedBefore(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('can\'t be 1');

        (new BarcodeUtilsSubscriber('coopcycle', 'secret', '1', true))->onKernelRequest();
    }

    public function testTheNumberFitsInTheLabel(): void
    {
        $this->expectException(\LogicException::class);

        (new BarcodeUtilsSubscriber('coopcycle', 'secret', '1000', true))->onKernelRequest();
    }

    public function testTheNumberIsHexadecimal(): void
    {
        $this->expectException(\LogicException::class);

        (new BarcodeUtilsSubscriber('coopcycle', 'secret', '2G', true))->onKernelRequest();
    }
}
