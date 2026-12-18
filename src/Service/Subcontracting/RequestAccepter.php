<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Sylius\ArbitraryPrice;
use AppBundle\Entity\Sylius\CalculateUsingPricingRules;
use AppBundle\Entity\Sylius\PricingStrategy;
use AppBundle\Entity\Sylius\UseArbitraryPrice;
use AppBundle\Service\DeliveryManager;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\PriceHelper;
use AppBundle\Sylius\Order\OrderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Accepts a request: creates its delivery for the contractor's store, like
 * any store delivery, so dispatch, couriers and the invoicing export work
 * unchanged, and the delivery can be subcontracted again.
 */
class RequestAccepter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RequestTaskFactory $taskFactory,
        private DeliveryManager $deliveryManager,
        private DeliveryOrderManager $deliveryOrderManager,
        private PriceHelper $priceHelper,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * A request can't be accepted once it has expired, so a late click can't
     * win over the contractor, who has taken the delivery back.
     *
     * @return bool false when the request had expired: it is marked so instead
     */
    public function accept(SubcontractRequest $request, \DateTimeInterface $now): bool
    {
        if ($request->isExpired($now)) {
            $request->expire();

            $this->subcontractingLogger->info('Subcontract request expired before it was accepted', [
                'contractor' => $request->getContractor()->getHost(),
                'remote_id' => $request->getRemoteId(),
            ]);

            return false;
        }

        $store = $request->getContractor()->getStore();

        $delivery = Delivery::createWithTasks(...$this->taskFactory->createTasks($request));
        $store->addDelivery($delivery);
        $this->setReferences($delivery, $request);
        $this->deliveryManager->calculateRoute($delivery);

        $request->accept($delivery);

        $this->entityManager->persist($delivery);

        $order = $this->deliveryOrderManager->createOrder($delivery, [
            'pricingStrategy' => $this->getPricingStrategy($request),
        ]);
        $order->setState(OrderInterface::STATE_ACCEPTED);

        $this->subcontractingLogger->info('Subcontract request accepted', [
            'contractor' => $request->getContractor()->getHost(),
            'remote_id' => $request->getRemoteId(),
            'delivery_id' => $delivery->getId(),
        ]);

        return true;
    }

    /**
     * The delivery keeps the references of the system it came from, so it
     * can be searched for and passed on down a chain, and the contractor's
     * order number, so our invoices tell it which of its orders they are for.
     */
    private function setReferences(Delivery $delivery, SubcontractRequest $request): void
    {
        $payload = $request->getPayload();

        if (!empty($payload['externalReference'])) {
            $delivery->setExternalReference($payload['externalReference']);
        }

        if (!empty($payload['orderNumber'])) {
            $delivery->setMetadata(SubcontractRequest::DELIVERY_ORDER_NUMBER_METADATA, $payload['orderNumber']);
        }
    }

    /**
     * The contractor sends its price before tax, or no price at all
     * when we price its deliveries with its store's pricing rules.
     */
    private function getPricingStrategy(SubcontractRequest $request): PricingStrategy
    {
        if (is_null($request->getPrice())) {
            return new CalculateUsingPricingRules();
        }

        // Our prices are stored tax included
        $price = intval(round($request->getPrice() * (1 + $this->priceHelper->getTaxRateAmount())));

        return new UseArbitraryPrice(new ArbitraryPrice(null, $price));
    }
}
