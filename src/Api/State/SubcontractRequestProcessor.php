<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\SubcontractRequestInput;
use AppBundle\Entity\Subcontracting\ContractorRepository;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Security\TokenStoreExtractor;
use AppBundle\Service\Subcontracting\RequestReceiver;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class SubcontractRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private TokenStoreExtractor $storeExtractor,
        private ContractorRepository $contractorRepository,
        private RequestReceiver $receiver,
    ) {
    }

    /**
     * @param SubcontractRequestInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): SubcontractRequest
    {
        $store = $this->storeExtractor->extractStore();
        $contractor = is_null($store) ? null : $this->contractorRepository->findOneByStore($store);

        if (is_null($contractor)) {
            throw new AccessDeniedHttpException('This API app does not belong to a contractor');
        }

        return $this->receiver->receive($contractor, $data, Carbon::now());
    }
}
