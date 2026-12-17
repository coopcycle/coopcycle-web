<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\ApiApp;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Service\OAuth2ClientFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;

/**
 * The API app a contractor calls us with, made with the contractor, and the
 * connection code that hands its credentials over to them.
 *
 * @see ConnectionCode
 */
class ContractorConnection
{
    public const SCOPE = 'subcontracting';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private OAuth2ClientFactory $clientFactory,
    ) {}

    /**
     * The newest active API app of the contractor's store with the subcontracting scope,
     * made by hand before connection codes existed, or by connect().
     */
    public function findApiApp(Contractor $contractor): ?ApiApp
    {
        $apiApps = $this->entityManager->getRepository(ApiApp::class)
            ->findBy(['store' => $contractor->getStore()], ['id' => 'DESC']);

        foreach ($apiApps as $apiApp) {
            $client = $apiApp->getOauth2Client();
            $scopes = array_map(fn ($scope) => (string) $scope, $client->getScopes());

            if ($client->isActive() && in_array(self::SCOPE, $scopes, true)) {
                return $apiApp;
            }
        }

        return null;
    }

    /**
     * Makes the API app when the store has none yet. Flushed by the caller.
     */
    public function connect(Contractor $contractor): ApiApp
    {
        $apiApp = $this->findApiApp($contractor);

        if (!is_null($apiApp)) {
            return $apiApp;
        }

        $apiApp = new ApiApp();
        $apiApp->setName($contractor->getStore()->getName());
        $apiApp->setStore($contractor->getStore());
        $apiApp->setOauth2Client($this->clientFactory->create($apiApp->getName(), [self::SCOPE]));

        $this->entityManager->persist($apiApp);

        return $apiApp;
    }

    /**
     * New client and event secrets: the old code stops working at once.
     * Flushed by the caller.
     */
    public function renew(Contractor $contractor): void
    {
        $apiApp = $this->connect($contractor);
        $oldClient = $apiApp->getOauth2Client();

        $oldClient->setActive(false);
        $this->entityManager->createQueryBuilder()
            ->update(AccessToken::class, 'token')
            ->set('token.revoked', ':revoked')
            ->where('token.client = :client')
            ->setParameter('revoked', true)
            ->setParameter('client', $oldClient->getIdentifier())
            ->getQuery()
            ->execute();

        $apiApp->setOauth2Client($this->clientFactory->create($apiApp->getName(), [self::SCOPE]));

        $contractor->setEventSecret(Contractor::makeEventSecret());
    }

    /**
     * @param string $baseUrl the address of this instance
     */
    public function code(Contractor $contractor, string $baseUrl): ?ConnectionCode
    {
        $apiApp = $this->findApiApp($contractor);

        if (is_null($apiApp)) {
            return null;
        }

        return new ConnectionCode(
            $baseUrl,
            $apiApp->getOauth2Client()->getIdentifier(),
            (string) $apiApp->getOauth2Client()->getSecret(),
            $contractor->getEventSecret(),
        );
    }
}
