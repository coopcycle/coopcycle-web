<?php

declare(strict_types=1);

namespace Tests\AppBundle\Service\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\SubcontractorClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class SubcontractorClientTest extends TestCase
{
    const TOKEN_RESPONSE = <<<JSON
    {"token_type":"Bearer","expires_in":3600,"access_token":"t0k3n"}
    JSON;

    const PENDING_RESPONSE = <<<JSON
    {"id":42,"remoteId":"0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01","state":"pending","rejectionReason":null,"tasks":[]}
    JSON;

    public function testSendsWithATokenItFetchesOnce(): void
    {
        $calls = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls) {
            $calls[] = compact('method', 'url', 'options');

            return str_ends_with($url, '/oauth2/token')
                ? new MockResponse(self::TOKEN_RESPONSE)
                : new MockResponse(self::PENDING_RESPONSE, ['http_code' => 201]);
        });

        $subcontractorClient = new SubcontractorClient($client, new ArrayAdapter(), new NullLogger());

        $request = $subcontractorClient->send($this->createSubcontractor(), ['remoteId' => '0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01']);
        $subcontractorClient->send($this->createSubcontractor(), ['remoteId' => '0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01']);

        $this->assertSame(42, $request['id']);
        $this->assertSame('pending', $request['state']);

        $this->assertCount(3, $calls);
        $this->assertSame('https://b.coopcycle.org/oauth2/token', $calls[0]['url']);
        $this->assertSame('grant_type=client_credentials&client_id=client&client_secret=s3cr3t&scope=subcontracting', $calls[0]['options']['body']);
        $this->assertSame('https://b.coopcycle.org/api/subcontracting/requests', $calls[1]['url']);
        $this->assertContains('Authorization: Bearer t0k3n', $calls[1]['options']['headers']);
        $this->assertSame('https://b.coopcycle.org/api/subcontracting/requests', $calls[2]['url']);
    }

    public function testWithdrawingAnAcceptedRequestThrows(): void
    {
        $client = new MockHttpClient(fn(string $method, string $url) => str_ends_with($url, '/oauth2/token')
            ? new MockResponse(self::TOKEN_RESPONSE)
            : new MockResponse('{"detail":"Subcontract request #42 is already accepted"}', ['http_code' => 409]));

        $subcontract = Subcontract::create($this->createSubcontractor(), Delivery::create(), [], 800, ['a.coopcycle.org'], new \DateTimeImmutable());
        $subcontract->received(42);

        $this->expectException(RequestAlreadyAcceptedException::class);
        $this->expectExceptionMessage(sprintf('Coop B has already accepted subcontract %s', $subcontract->getId()));

        (new SubcontractorClient($client, new ArrayAdapter(), new NullLogger()))->withdraw($subcontract);
    }

    public function testWithdrawsByTheSubcontractorsId(): void
    {
        $urls = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$urls) {
            $urls[] = $url;

            return str_ends_with($url, '/oauth2/token')
                ? new MockResponse(self::TOKEN_RESPONSE)
                : new MockResponse('{"id":42,"state":"withdrawn"}');
        });

        $subcontract = Subcontract::create($this->createSubcontractor(), Delivery::create(), [], 800, ['a.coopcycle.org'], new \DateTimeImmutable());
        $subcontract->received(42);

        (new SubcontractorClient($client, new ArrayAdapter(), new NullLogger()))->withdraw($subcontract);

        $this->assertSame('https://b.coopcycle.org/api/subcontracting/requests/42/withdraw', $urls[1]);
    }

    private function createSubcontractor(): Subcontractor
    {
        return (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.org')
            ->setClientId('client')
            ->setClientSecret('s3cr3t');
    }
}
