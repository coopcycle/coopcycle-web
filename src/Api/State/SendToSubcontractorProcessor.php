<?php

declare(strict_types=1);

namespace AppBundle\Api\State;

use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\SendToSubcontractorInput;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\Exception\SubcontractNotAllowedException;
use AppBundle\Service\Subcontracting\Exception\UnpricedDeliveryException;
use AppBundle\Service\Subcontracting\SubcontractSender;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A dispatcher sends a delivery to a subcontractor, from one or more of its tasks.
 *
 * Answers with the delivery's tasks, which now point at the subcontract, so
 * the dispatch board can update them at once, like after a warehouse relay.
 * A refusal is explained in the dispatcher's language.
 */
class SendToSubcontractorProcessor implements ProcessorInterface
{
    public function __construct(
        private ItemProvider $provider,
        private SubcontractSender $sender,
        private NormalizerInterface $normalizer,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param SendToSubcontractorInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        /** @var ?Subcontractor $subcontractor */
        $subcontractor = $this->provider->provide($operation, $uriVariables, $context);
        if (is_null($subcontractor)) {
            throw new NotFoundHttpException('Subcontractor not found');
        }

        $delivery = $this->getDelivery($data->tasks);

        try {
            $subcontract = $this->sender->send($delivery, $subcontractor, Carbon::now());
        } catch (SubcontractNotAllowedException $e) {
            throw new ConflictHttpException($this->trans(sprintf('subcontracting.send.error.%s', $e->getReason()), $subcontractor), $e);
        } catch (UnpricedDeliveryException $e) {
            throw new ConflictHttpException($this->trans('subcontracting.send.error.unpriced', $subcontractor), $e);
        }

        return new JsonResponse([
            'tasks' => array_map(
                fn (Task $task): array => $this->normalizer->normalize($task, 'jsonld', ['groups' => ['task', 'delivery', 'address']]),
                $subcontract->getTasks(),
            ),
        ], 201);
    }

    /**
     * @param Task[] $tasks
     */
    private function getDelivery(array $tasks): Delivery
    {
        $deliveries = array_unique(array_map(fn (Task $task): ?int => $task->getDelivery()?->getId(), $tasks));

        if (1 !== count($deliveries) || is_null($deliveries[0] ?? null)) {
            throw new BadRequestHttpException($this->translator->trans('subcontracting.send.error.one_delivery'));
        }

        return $tasks[0]->getDelivery();
    }

    private function trans(string $key, Subcontractor $subcontractor): string
    {
        return $this->translator->trans($key, ['%subcontractor%' => $subcontractor->getName()]);
    }
}
