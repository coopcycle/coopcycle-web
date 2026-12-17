<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\Exception\SubcontractPickedUpException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Calls a subcontractor's API, with the OAuth credentials of the ApiApp it
 * created for us (client credentials, scope "subcontracting").
 *
 * @see docs/subcontracting.md
 */
class SubcontractorClient
{
    public const REQUESTS_PATH = '/api/subcontracting/requests';
    public const TOKEN_PATH = '/oauth2/token';

    public function __construct(
        private HttpClientInterface $client,
        private CacheInterface $cache,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * Idempotent: the subcontractor returns the request it already has for the same remoteId.
     *
     * @return array the request as the subcontractor has it: id, remoteId, state, rejectionReason
     */
    public function send(Subcontractor $subcontractor, array $payload): array
    {
        return $this->call($subcontractor, 'POST', self::REQUESTS_PATH, ['json' => $payload]);
    }

    /**
     * @throws RequestAlreadyAcceptedException
     * @throws ExceptionInterface when the subcontractor can't be reached, or answers an error
     */
    /**
     * The request as the subcontractor sees it: its state and the status of each task, by our reference.
     *
     * @return array<string,mixed> state, rejectionReason, and tasks: a list of {ref, status}
     *
     * @throws ExceptionInterface
     */
    public function get(Subcontract $subcontract): array
    {
        $path = sprintf('%s/%d', self::REQUESTS_PATH, $subcontract->getRemoteId());

        return $this->call($subcontract->getSubcontractor(), 'GET', $path);
    }

    public function withdraw(Subcontract $subcontract): array
    {
        $subcontractor = $subcontract->getSubcontractor();
        $path = sprintf('%s/%d/withdraw', self::REQUESTS_PATH, $subcontract->getRemoteId());

        try {
            return $this->call($subcontractor, 'POST', $path);
        } catch (ExceptionInterface $e) {
            if (409 === $e->getCode()) {
                throw new RequestAlreadyAcceptedException(
                    sprintf('%s has already accepted subcontract %s', $subcontractor->getName(), $subcontract->getId()),
                    409,
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * @throws SubcontractPickedUpException
     * @throws ExceptionInterface when the subcontractor can't be reached, or answers an error
     */
    public function cancel(Subcontract $subcontract): array
    {
        $subcontractor = $subcontract->getSubcontractor();
        $path = sprintf('%s/%d/cancel', self::REQUESTS_PATH, $subcontract->getRemoteId());

        try {
            return $this->call($subcontractor, 'POST', $path);
        } catch (ExceptionInterface $e) {
            if (409 === $e->getCode()) {
                throw new SubcontractPickedUpException(
                    sprintf('%s can no longer cancel subcontract %s', $subcontractor->getName(), $subcontract->getId()),
                    409,
                    $e
                );
            }

            throw $e;
        }
    }

    private function call(Subcontractor $subcontractor, string $method, string $path, array $options = []): array
    {
        try {
            $response = $this->client->request($method, $subcontractor->getBaseUrl() . $path, array_merge($options, [
                'auth_bearer' => $this->getAccessToken($subcontractor),
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 10,
            ]));

            // Throws on 3xx, 4xx and 5xx
            return $response->toArray();
        } catch (ExceptionInterface $e) {
            $this->subcontractingLogger->error(sprintf('Call to the subcontractor failed: %s', $e->getMessage()), [
                'subcontractor' => $subcontractor->getHost(),
                'method' => $method,
                'path' => $path,
            ]);

            throw $e;
        }
    }

    /**
     * The token is cached until shortly before it expires. The cache key
     * includes the credentials, so editing them takes effect right away.
     */
    private function getAccessToken(Subcontractor $subcontractor): string
    {
        $key = sprintf('subcontractor_token_%s', hash('xxh3', $subcontractor->getBaseUrl() . $subcontractor->getClientId() . $subcontractor->getClientSecret()));

        return $this->cache->get($key, function (ItemInterface $item) use ($subcontractor) {
            $response = $this->client->request('POST', $subcontractor->getBaseUrl() . self::TOKEN_PATH, [
                'body' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $subcontractor->getClientId(),
                    'client_secret' => $subcontractor->getClientSecret(),
                    'scope' => 'subcontracting',
                ],
                'timeout' => 10,
            ]);

            $token = $response->toArray();
            $item->expiresAfter(max(60, $token['expires_in'] - 60));

            return $token['access_token'];
        });
    }
}
