<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tasks of a delivery we accepted from a contractor can't simply be cancelled:
 * the contractor would never know, and would wait for a delivery nobody does.
 * Our dispatchers give the delivery back instead (see RequestCanceller), which
 * tells the contractor.
 *
 * The entity manager is passed in, so a Doctrine listener can use this too.
 *
 * @see docs/subcontracting.md
 */
class ContractorTaskGuard
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * Why these tasks can't be cancelled, for our dispatchers. Null when they
     * can, including while the request is being cancelled or given back.
     */
    public function refusalToCancel(EntityManagerInterface $entityManager, Task ...$tasks): ?string
    {
        foreach ($tasks as $task) {
            // Cheap check first: only tasks created from a request carry the contractor's reference
            if (!isset($task->getMetadata()[SubcontractRequest::TASK_REF_METADATA]) || is_null($task->getDelivery())) {
                continue;
            }

            /** @var ?SubcontractRequest $request */
            $request = $entityManager->getRepository(SubcontractRequest::class)->findOneBy(['delivery' => $task->getDelivery()]);

            if (null !== $request && $request->isAccepted()) {
                return $this->translator->trans('subcontracting.cancel.error.done_for_contractor', [
                    '%contractor%' => $request->getContractorName(),
                ]);
            }
        }

        return null;
    }
}
