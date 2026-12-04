<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Subcontracting\Contractor;
use PHPUnit\Framework\TestCase;

class ContractorTest extends TestCase
{
    public function testEventsUrlIsBuiltFromTheBaseUrl(): void
    {
        $contractor = (new Contractor())->setBaseUrl('https://a.coopcycle.org/');

        $this->assertSame('https://a.coopcycle.org', $contractor->getBaseUrl());
        $this->assertSame('a.coopcycle.org', $contractor->getHost());
        $this->assertSame('https://a.coopcycle.org/api/subcontracting/events', $contractor->getEventsUrl());
    }
}
