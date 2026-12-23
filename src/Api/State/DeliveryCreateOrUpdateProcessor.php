<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Symfony\Validator\Exception\ValidationException;
use AppBundle\Api\Dto\DeliveryFromTasksInput;
use AppBundle\Api\Dto\DeliveryInputDto;
use AppBundle\Domain\Order\Event\OrderPriceUpdated;
use AppBundle\Entity\Delivery;
use AppBundle\Message\DeliveryUpdated;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\Sylius\ArbitraryPrice;
use AppBundle\Entity\Sylius\UpdateManualSupplements;
use AppBundle\Entity\Sylius\UseArbitraryPrice;
use AppBundle\Entity\Sylius\CalculateUsingPricingRules;
use AppBundle\Pricing\ManualSupplement;
use AppBundle\Pricing\ManualSupplements;
use AppBundle\Pricing\PricingManager;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\OrderManager;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use AppBundle\Service\Subcontracting\Exception\DeliveryNotRetryableException;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Sylius\Payment\Context as PaymentContext;
use Psr\Log\LoggerInterface;
use Recurr\Exception\InvalidRRule;
use Recurr\Rule;
use Sylius\Component\Order\Processor\OrderProcessorInterface;
use Sylius\Component\Payment\Repository\PaymentMethodRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class DeliveryCreateOrUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly DeliveryProcessor $decorated,
        private readonly ManualSupplementsProcessor $manualSupplementsProcessor,
        private readonly ProcessorInterface $persistProcessor,
        private readonly PricingManager $pricingManager,
        private readonly DeliveryOrderManager $deliveryOrderManager,
        private readonly OrderManager $orderManager,
        private readonly MessageBusInterface $eventBus,
        private readonly AuthorizationCheckerInterface $authorizationCheckerInterface,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger,
        private readonly PaymentMethodRepositoryInterface $paymentMethodRepository,
        private readonly PaymentContext $paymentContext,
        private readonly OrderProcessorInterface $orderPaymentProcessor,
        private readonly DeliveryRetrier $deliveryRetrier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param DeliveryInputDto|DeliveryFromTasksInput $data
     */
    public function process(
        $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): Delivery {

        /** @var Delivery $delivery */
        $delivery = $this->decorated->process($data, $operation, $uriVariables, $context);

        // The default API platform validator is called on the object returned by the Controller/Action
        // but we need to validate the delivery before we can create the order
        // @see ApiPlatform\Symfony\EventListener\ValidateListener
        $errors = $this->validator->validate($delivery);
        if (count($errors) > 0) {
            throw new ValidationException($errors);
        }

        // Extract manual supplements from the DTO
        /** @var ManualSupplements|null $manualSupplements */
        $manualSupplements = null;
        if ($this->authorizationCheckerInterface->isGranted(
                'ROLE_DISPATCHER'
            ) && $data instanceof DeliveryInputDto) {
            $manualSupplements = $this->manualSupplementsProcessor->process(
                $data,
                $operation,
                $uriVariables,
                $context
            );
        }

        /** @var ArbitraryPrice|null $arbitraryPrice */
        $arbitraryPrice = null;
        if ($this->authorizationCheckerInterface->isGranted(
                'ROLE_DISPATCHER'
            ) && $data instanceof DeliveryInputDto && $data->order?->arbitraryPrice) {
            $arbitraryPrice = new ArbitraryPrice(
                $data->order->arbitraryPrice->variantName,
                $data->order->arbitraryPrice->variantPrice
            );
        }

        /** @var PricingRuleSet|null $pricingRuleSet */
        $pricingRuleSet = null;
        if ($this->authorizationCheckerInterface->isGranted(
                'ROLE_DISPATCHER'
            ) && $data instanceof DeliveryInputDto) {
            $pricingRuleSet = $data->order?->pricingRuleSet;
        }

        $onCreatePricingStrategy = new CalculateUsingPricingRules(pricingRuleSet: $pricingRuleSet);

        if (!is_null($arbitraryPrice)) {
            $onCreatePricingStrategy = new UseArbitraryPrice($arbitraryPrice);
        } elseif (!is_null($manualSupplements)) {
            $onCreatePricingStrategy = new CalculateUsingPricingRules($manualSupplements, $pricingRuleSet);
        }

        $isCreateOrderMode = is_null($delivery->getId());

        if ($isCreateOrderMode) {
            $store = $delivery->getStore();
            if (!is_null($store)) {
                $store->addDelivery($delivery);
            }
        }

        $retryOf = $isCreateOrderMode && $data instanceof DeliveryInputDto ? $data->retryOf : null;
        if (!is_null($retryOf)) {
            if (!$this->authorizationCheckerInterface->isGranted('ROLE_DISPATCHER')) {
                throw new AccessDeniedHttpException('Only dispatchers can retry a delivery');
            }

            try {
                $this->deliveryRetrier->takeOver($retryOf, $delivery);
            } catch (DeliveryNotRetryableException $e) {
                throw new ConflictHttpException($this->translator->trans($e->getTranslationKey()), $e);
            }
        }

        /** @var OrderInterface $order */
        $order = null;
        if ($isCreateOrderMode) {
            // New delivery/order

            $order = $this->deliveryOrderManager->createOrder(
                $delivery,
                [
                    'pricingStrategy' => $onCreatePricingStrategy,
                ]
            );

            if ($this->authorizationCheckerInterface->isGranted('ROLE_DISPATCHER')) {
                $order->setState(OrderInterface::STATE_ACCEPTED);
            }
        } else {
            // Existing delivery/order

            $order = $delivery->getOrder();

            $isDispatcher = $this->authorizationCheckerInterface->isGranted('ROLE_DISPATCHER');

            // Store owners can modify a delivery until it has been assigned to a courier
            if (!$isDispatcher && $this->hasAssignedTasks($delivery)) {
                throw new AccessDeniedHttpException('Delivery can not be modified once it has been assigned');
            }

            if (!$isDispatcher && !is_null($order) && $data instanceof DeliveryInputDto) {
                // Store owners can not choose to keep the previous price:
                // the price is always re-calculated using the pricing rules,
                // keeping the manual supplements previously added by a dispatcher.
                // A price set manually by a dispatcher is kept as is.
                $oldTotal = $order->getTotal();
                $oldTaxTotal = $order->getTaxTotal();

                if ($order->getDeliveryPrice() instanceof ArbitraryPrice) {
                    $this->logger->info('Keeping existing arbitrary price', ['order' => $order->getId()]);
                } else {
                    $productVariants = $this->pricingManager->getProductVariantsWithPricingStrategy(
                        $delivery,
                        new CalculateUsingPricingRules($order->getManualSupplements())
                    );
                    $this->pricingManager->processDeliveryOrder($order, $productVariants);
                }

                if ($oldTotal !== $order->getTotal() || $oldTaxTotal !== $order->getTaxTotal()) {
                    $this->eventBus->dispatch(new OrderPriceUpdated($order,
                        $order->getTotal(),
                        $order->getTaxTotal(),
                        $oldTotal,
                        $oldTaxTotal
                    ));
                }
            }

            if ($isDispatcher) {
                if (is_null($order)) {
                    // Should not happen normally, but just in case
                    // if there is still some delivery created without an order
                    $order = $this->deliveryOrderManager->createOrder(
                        $delivery,
                        [
                            'pricingStrategy' => $onCreatePricingStrategy,
                        ]
                    );
                }

                $oldTotal = $order->getTotal();
                $oldTaxTotal = $order->getTaxTotal();

                // Choosing another rule set always re-prices the order with it,
                // a price can not mix lines from two rule sets
                $hasPricingRuleSetChanged = !is_null($pricingRuleSet)
                    && !PricingManager::isSamePricingRuleSet($pricingRuleSet, $this->pricingManager->resolvePricingRuleSet($delivery));

                if (!is_null($arbitraryPrice)) {
                    $productVariants = $this->pricingManager->getProductVariantsWithPricingStrategy(
                        $delivery,
                        new UseArbitraryPrice($arbitraryPrice)
                    );
                    $this->pricingManager->processDeliveryOrder(
                        $order,
                        $productVariants
                    );

                    // A price set manually replaces the rule set chosen, as it replaces the supplements
                    $order->setPricingRuleSet(null);
                } elseif ($hasPricingRuleSetChanged || ($data instanceof DeliveryInputDto && $data->order?->recalculatePrice)) {
                    $productVariants = $this->pricingManager->getProductVariantsWithPricingStrategy(
                        $delivery,
                        new CalculateUsingPricingRules($manualSupplements, $pricingRuleSet)
                    );
                    $this->pricingManager->processDeliveryOrder($order, $productVariants);

                    if ($hasPricingRuleSetChanged) {
                        $this->pricingManager->setChosenPricingRuleSet($order, $delivery, $pricingRuleSet);
                    }
                } elseif (!is_null($manualSupplements) && $this->hasManualSupplementsChanged($manualSupplements, $order)) {
                    $existingProductVariants = [];
                    foreach ($order->getItems() as $item) {
                        $existingProductVariants[] = $item->getVariant();
                    }

                    $productVariants = $this->pricingManager->getProductVariantsWithPricingStrategy(
                        $delivery,
                        new UpdateManualSupplements($manualSupplements, $existingProductVariants),
                    );

                    $this->pricingManager->processDeliveryOrder($order, $productVariants);
                } else {
                    $this->logger->info('Keeping existing price', ['order' => $order->getId()]);
                }

                if ($oldTotal !== $order->getTotal() || $oldTaxTotal !== $order->getTaxTotal()) {
                    $event = new OrderPriceUpdated($order,
                        $order->getTotal(),
                        $order->getTaxTotal(),
                        $oldTotal,
                        $oldTaxTotal
                    );
                    $this->eventBus->dispatch($event);
                }
            }
        }

        // Handle payment method if specified
        if ($data instanceof DeliveryInputDto && !is_null($data->order?->paymentMethod)) {
            $store = $delivery->getStore();
            if (null === $store) {
                $this->logger->warning('Payment method specified but no store found', [
                    'paymentMethod' => $data->order->paymentMethod,
                ]);
                throw new BadRequestHttpException('order.paymentMethod is not valid');
            }

            if (!in_array($data->order->paymentMethod, $this->deliveryOrderManager->getSupportedPaymentMethods($store), true)) {
                $this->logger->warning('Payment method is not enabled for this store', [
                    'paymentMethod' => $data->order->paymentMethod,
                    'store' => $store->getId(),
                    'supportedMethods' => $this->deliveryOrderManager->getSupportedPaymentMethods($store),
                ]);
                throw new BadRequestHttpException('order.paymentMethod is not valid');
            }

            $code = strtoupper($data->order->paymentMethod);

            $paymentMethod = $this->paymentMethodRepository->findOneByCode($code);
            if (null === $paymentMethod) {
                $this->logger->warning('Payment method not found', [
                    'paymentMethod' => $code,
                ]);
                throw new BadRequestHttpException('order.paymentMethod is not valid');
            }

            $this->paymentContext->setMethod($code);
            $this->orderPaymentProcessor->process($order);
        }

        /** @var string $rrule */
        $rrule = null;
        if ($this->authorizationCheckerInterface->isGranted(
                'ROLE_DISPATCHER'
            ) && $data instanceof DeliveryInputDto && $isCreateOrderMode) {
            $rrule = $data->rrule;
        }

        // Only when creating a new delivery/order
        if ($rrule) {
            $store = $delivery->getStore();

            $recurrRule = null;
            try {
                $recurrRule = new Rule($data->rrule);
            } catch (InvalidRRule $e) {
                $this->logger->warning('Invalid recurrence rule', [
                    'rule' => $data->rrule,
                    'exception' => $e->getMessage(),
                ]);
            }

            if ($recurrRule) {
                $recurrenceRule = $this->pricingManager->createRecurrenceRule(
                    $store,
                    $delivery,
                    $recurrRule,
                    $onCreatePricingStrategy,
                    $data->rruleStartDate,
                    $data->rruleEndDate
                );

                if (!is_null($recurrenceRule)) {
                    $order->setSubscription($recurrenceRule);

                    foreach ($delivery->getTasks() as $task) {
                        $task->setRecurrenceRule($recurrenceRule);
                    }
                }
            }
        }

        $isSavedOrder = false;
        if ($this->authorizationCheckerInterface->isGranted(
                'ROLE_DISPATCHER'
            ) && $data instanceof DeliveryInputDto && !is_null($data->order?->isSavedOrder)) {
            $isSavedOrder = $data->order->isSavedOrder;
            $this->orderManager->setBookmark($order, $isSavedOrder);
        }

        $this->persistProcessor->process($delivery, $operation, $uriVariables, $context);

        if (!is_null($retryOf)) {
            $this->deliveryRetrier->close($retryOf, $delivery);
        }

        // Let dispatchers know when a delivery has been modified by a store owner
        if (!$isCreateOrderMode && !$this->authorizationCheckerInterface->isGranted('ROLE_DISPATCHER')) {
            $this->eventBus->dispatch(new DeliveryUpdated($delivery));
        }

        return $delivery;
    }

    private function hasAssignedTasks(Delivery $delivery): bool
    {
        foreach ($delivery->getTasks() as $task) {
            if ($task->isAssigned()) {
                return true;
            }
        }

        return false;
    }

    private function hasManualSupplementsChanged(ManualSupplements $manualSupplements, OrderInterface $existingOrder): bool
    {
        $existingManualSupplements = $existingOrder->getManualSupplements();

        // Convert both arrays to maps indexed by pricing rule ID
        $existingMap = $this->buildSupplementMap($existingManualSupplements->orderSupplements);
        $newMap = $this->buildSupplementMap($manualSupplements->orderSupplements);

        if (count($existingMap) !== count($newMap)) {
            return true;
        }

        foreach ($newMap as $ruleId => $quantity) {
            if (!isset($existingMap[$ruleId]) || $existingMap[$ruleId] !== $quantity) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build a map of pricing rule ID => quantity for efficient comparison
     *
     * @param ManualSupplement[] $supplements
     * @return array<int, int> Map of pricing rule ID to quantity
     */
    private function buildSupplementMap(array $supplements): array
    {
        $map = [];

        foreach ($supplements as $supplement) {
            $ruleId = $supplement->pricingRule->getId();
            $map[$ruleId] = $supplement->quantity;
        }

        return $map;
    }
}
