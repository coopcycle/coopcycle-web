<?php

declare(strict_types=1);

namespace AppBundle\MessageHandler\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Subcontracting\SubcontractorRule;
use AppBundle\Message\DeliveriesCreated;
use AppBundle\Message\DeliveryCreated;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use AppBundle\Service\Subcontracting\Exception\SubcontractNotAllowedException;
use AppBundle\Service\Subcontracting\Exception\UnpricedDeliveryException;
use AppBundle\Service\Subcontracting\SubcontractSender;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sends new deliveries to the first subcontractor, by name, with a rule that
 * matches them. Listening to the creation messages, like the Cyke handler,
 * covers every entry point: dispatch, store form and API, imports, recurrences,
 * and deliveries we accepted from a contractor, which then go further down the chain.
 *
 * A delivery done again after failing at a subcontractor's waits for a
 * dispatcher to choose who does it.
 *
 * A delivery that can't be sent stays with us: it is logged, and an unpriced
 * delivery gets an incident from the sender.
 *
 * @see docs/subcontracting.md
 */
class SendNewDeliveriesToSubcontractors
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubcontractSender $sender,
        private LoggerInterface $subcontractingLogger,
        private bool $subcontractingEnabled = false,
    ) {
    }

    #[AsMessageHandler]
    public function onDeliveryCreated(DeliveryCreated $message): void
    {
        $this->sendAll([$message->getDeliveryId()]);
    }

    #[AsMessageHandler]
    public function onDeliveriesCreated(DeliveriesCreated $message): void
    {
        $this->sendAll($message->getDeliveryIds());
    }

    /**
     * @param int[] $deliveryIds
     */
    private function sendAll(array $deliveryIds): void
    {
        if (!$this->subcontractingEnabled) {
            return;
        }

        $subcontractors = $this->entityManager->getRepository(Subcontractor::class)
            ->findBy(['enabled' => true], ['name' => 'ASC']);

        $subcontractors = array_filter($subcontractors, fn(Subcontractor $subcontractor) => !$subcontractor->getRules()->isEmpty());
        if (empty($subcontractors)) {
            return;
        }

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findBy(['id' => $deliveryIds]);

        foreach ($deliveries as $delivery) {
            // Who is best placed depends on why it failed, and where the parcels are
            if (DeliveryRetrier::isRetry($delivery)) {
                continue;
            }

            $subcontractor = $this->findSubcontractor($delivery, $subcontractors);

            if (null !== $subcontractor) {
                $this->send($delivery, $subcontractor);
            }
        }
    }

    /**
     * @param Subcontractor[] $subcontractors
     */
    private function findSubcontractor(Delivery $delivery, array $subcontractors): ?Subcontractor
    {
        foreach ($subcontractors as $subcontractor) {
            $rules = array_filter($subcontractor->getRules()->toArray(), fn(SubcontractorRule $rule) => $rule->matches($delivery));

            if (!empty($rules)) {
                return $subcontractor;
            }
        }

        return null;
    }

    private function send(Delivery $delivery, Subcontractor $subcontractor): void
    {
        try {
            $this->sender->send($delivery, $subcontractor, Carbon::now());
        } catch (SubcontractNotAllowedException|UnpricedDeliveryException $e) {
            $this->subcontractingLogger->info('Delivery matches a subcontractor rule but was not sent', [
                'subcontractor' => $subcontractor->getHost(),
                'delivery_id' => $delivery->getId(),
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
