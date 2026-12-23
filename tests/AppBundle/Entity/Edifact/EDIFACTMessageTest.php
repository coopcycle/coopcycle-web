<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Edifact;

use AppBundle\Entity\Edifact\EDIFACTMessage;
use PHPUnit\Framework\TestCase;

class EDIFACTMessageTest extends TestCase
{
    public function testAReportHasTheDateItHappened(): void
    {
        $import = (new EDIFACTMessage())->setTransporter('DBSCHENKER')->setReference('REF1');
        $happenedAt = new \DateTime('2026-12-07 10:20:00');

        $this->assertEquals($happenedAt, EDIFACTMessage::createReport($import, 'LIV|CFM', $happenedAt)->getCreatedAt());
        // Set to now when it is persisted
        $this->assertNull(EDIFACTMessage::createReport($import, 'LIV|CFM')->getCreatedAt());
    }
}
