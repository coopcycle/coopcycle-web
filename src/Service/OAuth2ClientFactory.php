<?php

declare(strict_types=1);

namespace AppBundle\Service;

use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\OAuth2Grants;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;

/**
 * Makes the OAuth client of an API app, with fresh credentials.
 */
class OAuth2ClientFactory
{
    /**
     * @param string[] $scopes
     * @param bool $clientCredentials false for an API app used with an API key
     */
    public function create(string $name, array $scopes, bool $clientCredentials = true): Client
    {
        $identifier = hash('md5', random_bytes(16));
        $secret = hash('sha512', random_bytes(32));

        $client = new Client($name, $identifier, $secret);
        $client->setActive(true);
        $client->setScopes(...array_map(fn (string $scope) => new Scope($scope), $scopes));

        if ($clientCredentials) {
            $client->setGrants(new Grant(OAuth2Grants::CLIENT_CREDENTIALS));
        }

        return $client;
    }
}
