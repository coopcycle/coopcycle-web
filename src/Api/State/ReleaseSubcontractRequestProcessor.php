<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\ReleaseSubcontractRequestInput;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Service\Subcontracting\Exception\SubcontractCancelRefusedException;
use AppBundle\Service\Subcontracting\RequestCanceller;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One of our dispatchers gives a delivery back to the contractor before
 * pickup, with a reason: a courier shortage, for instance.
 */
class ReleaseSubcontractRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RequestCanceller $canceller,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param ReleaseSubcontractRequestInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): SubcontractRequest
    {
        $delivery = $data->task->getDelivery();

        /** @var ?SubcontractRequest $request */
        $request = is_null($delivery) ? null : $this->entityManager->getRepository(SubcontractRequest::class)->findOneBy(['delivery' => $delivery]);

        if (is_null($request)) {
            throw new NotFoundHttpException('This task is not done for a contractor');
        }

        try {
            $this->canceller->release($request, $data->reason);
        } catch (ConflictHttpException $e) {
            // Our own subcontractor could not stop: its refusal is already explained
            if ($e->getPrevious() instanceof SubcontractCancelRefusedException) {
                throw $e;
            }

            $key = $request->isPickedUp() ? 'subcontracting.release.error.picked_up' : 'subcontracting.release.error.not_accepted';

            throw new ConflictHttpException($this->translator->trans($key, ['%contractor%' => $request->getContractorName()]), $e);
        }

        return $request;
    }
}
