<?php

declare(strict_types=1);

namespace AppBundle\Integration\Rdc\Coopcycle;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\DeliveryRepository;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Exception\OrderNotCancellableException;
use AppBundle\Integration\Rdc\DTO\RdcApiServiceRequest;
use AppBundle\Integration\Rdc\Enum\ServiceStatus;
use AppBundle\Service\OrderManager;
use AppBundle\Service\Subcontracting\Exception\SubcontractCancelRefusedException;
use AppBundle\Service\Subcontracting\SubcontractCanceller;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Sylius\Component\Order\Model\OrderInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Applies the updates a requestor makes to its service request. Only the
 * cancellation is supported for now: the other changes are ignored.
 */
class RdcServiceRequestUpdater
{
    /**
     * Set on a delivery cancelled by its requestor: there is no need to cancel
     * its service request back on the requestor's node.
     */
    public const CANCELLED_BY_REQUESTOR = 'rdc.cancelled_by_requestor';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderManager $orderManager,
        private readonly SubcontractCanceller $subcontractCanceller,
        private readonly CreateIncident $createIncident,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param string $connectionId The connection the update came from
     */
    public function update(RdcApiServiceRequest $apiRequest, string $loUri, string $connectionId): void
    {
        if (ServiceStatus::CANCELLED !== $apiRequest->requestStatus) {
            $this->logger->info('RDC service request update ignored: only cancellations are supported', [
                'lo_uri' => $loUri,
                'request_status' => $apiRequest->requestStatus?->value,
            ]);

            return;
        }

        /** @var DeliveryRepository $repository */
        $repository = $this->entityManager->getRepository(Delivery::class);
        $delivery = $repository->findByLoUri($loUri);
        if (is_null($delivery)) {
            $this->logger->warning('RDC service request cancelled, but no delivery was created for it', [
                'lo_uri' => $loUri,
            ]);

            return;
        }

        // The webhook secret is shared by every connection: a requestor may only
        // cancel the deliveries of its own store
        $deliveryConnectionId = $delivery->getStore()?->getRdcConnectionId();
        if ($deliveryConnectionId !== $connectionId) {
            $this->logger->error('RDC service request cancelled by another connection than its delivery\'s, ignored', [
                'lo_uri' => $loUri,
                'delivery_id' => $delivery->getId(),
                'connection_id' => $connectionId,
                'delivery_connection_id' => $deliveryConnectionId,
            ]);

            return;
        }

        $order = $delivery->getOrder();
        if (is_null($order) || OrderInterface::STATE_CANCELLED === $order->getState()) {
            $this->logger->info('RDC service request cancelled, its delivery already is', [
                'lo_uri' => $loUri,
                'delivery_id' => $delivery->getId(),
            ]);

            return;
        }

        try {
            $this->stopSubcontractors($delivery);
        } catch (SubcontractCancelRefusedException $e) {
            $this->askForReview($delivery, $e->getMessage());

            $this->logger->error('RDC service request cancelled, but the subcontractor of its delivery can\'t stop', [
                'lo_uri' => $loUri,
                'delivery_id' => $delivery->getId(),
                'error' => $e->getMessage(),
            ]);

            return;
        }

        try {
            $this->orderManager->cancel($order, 'Cancelled by the requestor');
        } catch (HandlerFailedException $e) {
            // Already delivered, for instance: nothing to undo, a dispatcher has to look at it
            if ([] === $e->getWrappedExceptions(OrderNotCancellableException::class)) {
                throw $e;
            }

            $this->logger->error('RDC service request cancelled, but its delivery can no longer be', [
                'lo_uri' => $loUri,
                'delivery_id' => $delivery->getId(),
                'order_state' => $order->getState(),
                'error' => $e->getMessage(),
            ]);

            return;
        }

        // Saved with the cancelled tasks, before their status updates go out
        $delivery->setMetadata(self::CANCELLED_BY_REQUESTOR, true);
        $this->entityManager->flush();

        $this->logger->info('RDC delivery cancelled by its requestor', [
            'lo_uri' => $loUri,
            'delivery_id' => $delivery->getId(),
        ]);
    }

    /**
     * Cancelling the tasks would do it too, but in a worker they are only
     * cancelled once the message is handled: too late to know it was refused.
     *
     * @throws SubcontractCancelRefusedException
     */
    private function stopSubcontractors(Delivery $delivery): void
    {
        $tasks = array_values($delivery->getTasks());

        foreach ($tasks as $task) {
            // Null or final once the first task of the subcontract was handled
            $subcontract = $task->getSubcontract();
            if (!is_null($subcontract) && !$subcontract->getState()->isFinal()) {
                $this->subcontractCanceller->cancel($subcontract, ...$tasks);
            }
        }

        $this->entityManager->flush();
    }

    /**
     * The requestor believes it is cancelled: a dispatcher has to sort it out.
     */
    private function askForReview(Delivery $delivery, string $why): void
    {
        // When a dispatcher cancels it later, the requestor already knows
        $delivery->setMetadata(self::CANCELLED_BY_REQUESTOR, true);

        $pickup = $delivery->getPickup();

        // The requestor may update its cancelled service request again
        $alreadyAsked = $pickup->getIncidents()->exists(
            fn(int $key, Incident $incident): bool => Incident::STATUS_OPEN === $incident->getStatus()
                && Incident::CANCELLATION_REVIEW_NEEDED === $incident->getFailureReasonCode()
        );

        if (!$alreadyAsked) {
            $incident = new Incident();
            $incident->setTitle($this->translator->trans('rdc.incident.cancellation_refused'));
            $incident->setDescription($why);
            $incident->setFailureReasonCode(Incident::CANCELLATION_REVIEW_NEEDED);
            $incident->setTask($pickup);

            $this->createIncident->__invoke($incident, null);
        }

        $this->entityManager->flush();
    }
}
