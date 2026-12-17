<?php

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Service\Subcontracting\ConnectionCode;
use PHPUnit\Framework\TestCase;

class ConnectionCodeTest extends TestCase
{
    public function testTheCodeGivesBackWhatItHolds(): void
    {
        $code = (string) new ConnectionCode('https://b.coopcycle.org', 'abc', 'the/client+secret?', 'the event secret');

        $this->assertStringStartsWith('ccsub1.', $code);
        // Safe to paste anywhere: no padding, no character an URL or a mail would change
        $this->assertMatchesRegularExpression('/^ccsub1\.[A-Za-z0-9_-]+$/', $code);

        $decoded = ConnectionCode::fromString($code);

        $this->assertSame('https://b.coopcycle.org', $decoded->baseUrl);
        $this->assertSame('abc', $decoded->clientId);
        $this->assertSame('the/client+secret?', $decoded->clientSecret);
        $this->assertSame('the event secret', $decoded->eventSecret);
    }

    public function testACodeCutOnSeveralLinesStillWorks(): void
    {
        $code = (string) new ConnectionCode('https://b.coopcycle.org', 'abc', 'def', 'ghi');

        $decoded = ConnectionCode::fromString("  " . chunk_split($code, 20, "\n") . "\n");

        $this->assertSame('def', $decoded->clientSecret);
    }

    /**
     * @dataProvider notCodes
     */
    public function testWhatIsNotACodeIsRefused(string $notACode): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ConnectionCode::fromString($notACode);
    }

    public static function notCodes(): iterable
    {
        $whole = (string) new ConnectionCode('https://b.coopcycle.org', 'abc', 'def', 'ghi');

        yield 'empty' => [''];
        yield 'a client secret pasted alone' => ['3f2a9c'];
        yield 'another version' => ['ccsub2.' . substr($whole, strlen('ccsub1.'))];
        yield 'cut short' => [substr($whole, 0, 40)];
        yield 'not base64' => ['ccsub1.!!!'];
        yield 'no event secret' => ['ccsub1.' . rtrim(strtr(base64_encode(json_encode([
            'url' => 'https://b.coopcycle.org',
            'client_id' => 'abc',
            'client_secret' => 'def',
        ])), '+/', '-_'), '=')];
    }
}
