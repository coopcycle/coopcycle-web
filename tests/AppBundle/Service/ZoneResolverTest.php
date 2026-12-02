<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service;

use AppBundle\Entity\Package;
use AppBundle\Entity\Zone;
use AppBundle\Service\ZoneResolver;
use ApiPlatform\Api\IriConverterInterface;
use ApiPlatform\Exception\ItemNotFoundException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class ZoneResolverTest extends TestCase
{
    private TestHandler $logs;
    private Logger $logger;

    protected function setUp(): void
    {
        $this->logs = new TestHandler();
        $this->logger = new Logger('test', [$this->logs]);
    }

    public function testItResolvesEachIriToItsZone(): void
    {
        $paris = new Zone();
        $montreuil = new Zone();
        $resolver = $this->resolver(['/api/zones/1' => $paris, '/api/zones/2' => $montreuil]);

        $zones = $resolver->resolve(['/api/zones/1', '/api/zones/2'], $this->logger);

        $this->assertSame([$paris, $montreuil], $zones);
        $this->assertFalse($this->logs->hasErrorRecords());
    }

    public function testItSkipsWhatIsNotAZone(): void
    {
        $paris = new Zone();
        $resolver = $this->resolver(['/api/zones/1' => $paris, '/api/packages/1' => new Package()]);

        $zones = $resolver->resolve([
            '/api/zones/404',
            '/api/packages/1',
            '/api/zones/1',
            12,
        ], $this->logger, ['rdc_connection_id' => 'BOL.MEMBER.PROVIDER']);

        $this->assertSame([$paris], $zones);
        $this->assertTrue($this->logs->hasErrorThatContains('Zone IRI "/api/zones/404" is not a zone'));
        $this->assertTrue($this->logs->hasErrorThatContains('Zone IRI "/api/packages/1" is not a zone'));
        $this->assertTrue($this->logs->hasErrorThatContains('Zone IRI "int" is not a zone'));
        $this->assertSame(['rdc_connection_id' => 'BOL.MEMBER.PROVIDER'], $this->logs->getRecords()[0]['context']);
    }

    /**
     * @param array<string,object> $resources By IRI, the others are not found
     */
    private function resolver(array $resources): ZoneResolver
    {
        $iriConverter = $this->createMock(IriConverterInterface::class);
        $iriConverter->method('getResourceFromIri')->willReturnCallback(
            fn (string $iri) => $resources[$iri] ?? throw new ItemNotFoundException(sprintf('Not found: %s', $iri))
        );

        return new ZoneResolver($iriConverter);
    }
}
