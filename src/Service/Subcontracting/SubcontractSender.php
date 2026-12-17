<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Action\Incident\CreateIncident;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Enum\SubcontractingPriceMode;
use AppBundle\Message\Subcontracting\ExpireSubcontract;
use AppBundle\Message\Subcontracting\SendSubcontract;
use AppBundle\Service\Subcontracting\Exception\SubcontractNotAllowedException;
use AppBundle\Service\Subcontracting\Exception\UnpricedDeliveryException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Hands a delivery to a subcontractor coop.
 *
 * The subcontract is saved right away, so the dispatch board shows the tasks
 * as waiting for the subcontractor. The request itself is sent asynchronously
 * and retried, and taken back if the subcontractor hasn't answered when it expires.
 *
 * @see docs/subcontracting.md
 */
class SubcontractSender
{
    public const UNPRICED_FAILURE_REASON = 'PRICE_REVIEW_NEEDED';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
        private CreateIncident $createIncident,
        private TranslatorInterface $translator,
        private LoggerInterface $subcontractingLogger,
        private string $instanceHost,
    ) {
    }

    /**
     * @throws SubcontractNotAllowedException
     * @throws UnpricedDeliveryException when the delivery has no price: an incident is opened on its pickup
     */
    public function send(Delivery $delivery, Subcontractor $subcontractor, \DateTimeInterface $now): Subcontract
    {
        $tasks = array_values($delivery->getTasks());

        $this->assertAllowed($delivery, $subcontractor, $tasks);

        $subcontract = Subcontract::create(
            $subcontractor,
            $delivery,
            $tasks,
            $this->getPrice($delivery, $subcontractor),
            [$this->instanceHost],
            \DateTimeImmutable::createFromInterface($now)->modify(sprintf('+%d minutes', $subcontractor->getAcceptTimeout())),
        );

        $this->entityManager->persist($subcontract);
        $this->entityManager->flush();

        $this->messageBus->dispatch(new SendSubcontract($subcontract->getId()));
        $this->messageBus->dispatch(new ExpireSubcontract($subcontract->getId()), [
            new DelayStamp($subcontractor->getAcceptTimeout() * 60 * 1000),
        ]);

        $this->subcontractingLogger->info('Delivery handed to a subcontractor', [
            'subcontractor' => $subcontractor->getHost(),
            'subcontract_id' => $subcontract->getId(),
            'delivery_id' => $delivery->getId(),
        ]);

        return $subcontract;
    }

    /**
     * @param Task[] $tasks
     */
    private function assertAllowed(Delivery $delivery, Subcontractor $subcontractor, array $tasks): void
    {
        if (!$subcontractor->isEnabled()) {
            throw new SubcontractNotAllowedException(SubcontractNotAllowedException::DISABLED, sprintf('Subcontractor "%s" is disabled', $subcontractor->getName()));
        }

        // Only possible once we work for someone ourselves: the chain then carries their hosts
        if ($subcontractor->getHost() === $this->instanceHost) {
            throw new SubcontractNotAllowedException(SubcontractNotAllowedException::SAME_INSTANCE, sprintf('Subcontractor "%s" is this instance', $subcontractor->getName()));
        }

        // A cancelled subcontract keeps its cancelled tasks: they are refused below, as not to do
        $handedOver = array_filter($tasks, fn(Task $task) => !is_null($task->getSubcontract()) && !$task->getSubcontract()->getState()->isFinal());
        if (!empty($handedOver)) {
            throw new SubcontractNotAllowedException(SubcontractNotAllowedException::ALREADY_HANDED_OVER, sprintf('Delivery #%d is already handed to a subcontractor', $delivery->getId()));
        }

        $started = array_filter($tasks, fn(Task $task) => $task->isAssigned() || Task::STATUS_TODO !== $task->getStatus());
        if (!empty($started)) {
            throw new SubcontractNotAllowedException(SubcontractNotAllowedException::STARTED, sprintf('Delivery #%d has tasks that are assigned or no longer to do', $delivery->getId()));
        }
    }

    /**
     * In cents, before tax. Null when the subcontractor prices the delivery itself.
     *
     * Whatever the price mode, a delivery without a price is not sent:
     * we must not owe a subcontractor for a delivery we may not bill.
     *
     * @throws UnpricedDeliveryException
     */
    private function getPrice(Delivery $delivery, Subcontractor $subcontractor): ?int
    {
        $order = $delivery->getOrder();
        $total = $order?->getItemsTotalExcludingTax() ?? 0;

        if ($total <= 0) {
            $this->openUnpricedIncident($delivery, $subcontractor);

            throw new UnpricedDeliveryException(sprintf('Delivery #%d has no price', $delivery->getId()));
        }

        if (SubcontractingPriceMode::SUBCONTRACTOR_PRICING === $subcontractor->getPriceMode()) {
            return null;
        }

        return intval(round($total * $subcontractor->getSharePercent() / 100));
    }

    private function openUnpricedIncident(Delivery $delivery, Subcontractor $subcontractor): void
    {
        $incident = new Incident();
        $incident->setTitle($this->translator->trans('subcontracting.incident.unpriced', [
            '%subcontractor%' => $subcontractor->getName(),
        ]));
        $incident->setFailureReasonCode(self::UNPRICED_FAILURE_REASON);
        $incident->setTask($delivery->getPickup());

        $this->createIncident->__invoke($incident, null);

        $this->subcontractingLogger->warning('Delivery not handed to a subcontractor: it has no price', [
            'subcontractor' => $subcontractor->getHost(),
            'delivery_id' => $delivery->getId(),
        ]);
    }
}
