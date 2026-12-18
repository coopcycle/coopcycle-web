<?php

namespace AppBundle\Api\State;

use AppBundle\Entity\Subcontracting\SubcontractRequest;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\State\Pagination\PaginatorInterface;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\Doctrine\Orm\Extension\QueryResultCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use AppBundle\Api\Dto\InvoiceLineItem;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Sylius\ExportCommand;
use AppBundle\Entity\Sylius\Order;
use AppBundle\Entity\Sylius\ProductRepository;
use AppBundle\Service\SettingsManager;
use AppBundle\Sylius\Order\AdjustmentInterface;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Sylius\Order\OrderItemInterface;
use AppBundle\Sylius\Product\ProductInterface;
use AppBundle\Sylius\Product\ProductVariantFactory;
use AppBundle\Sylius\Product\ProductVariantInterface;
use AppBundle\Utils\PriceFormatter;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use ShipMonk\DoctrineEntityPreloader\EntityPreloader;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

final class InvoiceLineItemsProvider implements ProviderInterface
{
    private const PENDING_OPERATION = '_api_/invoice_line_items/pending_get_collection';

    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly ProductVariantFactory $productVariantFactory,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly SettingsManager $settingsManager,
        private readonly TranslatorInterface $translator,
        private readonly PriceFormatter $priceFormatter,
        private readonly InvoiceLineItemAmountCalculator $amountCalculator,
        private readonly InvoiceLineItemStateFilter $stateFilter,
        private readonly string $locale,
        private readonly bool $packageDeliveryUiPriceBreakdownEnabled,
        private readonly iterable $collectionExtensions,
    )
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $resourceClass = $operation->getClass();

        $qb = $this->entityManager->getRepository(Order::class)->createOptimizedQueryBuilder('o')
            // Additional optimization: preload relations with composite keys
            ->addSelect('v', 'vr', 'ex')
            ->leftJoin('o.vendors', 'v')
            ->leftJoin('v.restaurant', 'vr')
            ->leftJoin('o.exports', 'ex');

        // Orders still in an intermediary state are not invoiceable; the
        // dedicated "pending" operation lists them so they can be chased up
        if (self::PENDING_OPERATION === $operation->getName()) {
            $this->stateFilter->applyPending($qb, 'o');
        } else {
            $this->stateFilter->apply($qb, 'o');
        }

        $queryNameGenerator = new QueryNameGenerator();
        foreach ($this->collectionExtensions as $extension) {
            $extension->applyToCollection(
                $qb,
                $queryNameGenerator,
                $resourceClass,
                $operation,
                $context
            );

            if (
                $extension instanceof QueryResultCollectionExtensionInterface
                &&
                $extension->supportsResult($resourceClass, $operation, $context)
            ) {
                return $this->postProcessResult(
                    $extension->getResult($qb, $resourceClass, $operation, $context),
                    $operation->getName()
                );
            }
        }

        return $this->postProcessResult($qb->getQuery()->getResult(), $operation->getName());
    }

    /**
     * @param PaginatorInterface|array $data
     */
    private function postProcessResult(iterable $data, string $operationName): iterable
    {
        $orders = iterator_to_array($data);

        // Optimization: to avoid extra queries preload one-to-many relations that will be used later
        $this->preloadEntities($orders);

        $onDemandDeliveryProduct = $this->productRepository->findOnDemandDeliveryProduct();

        $invoiceLineItems = array_map(fn ($o) => $this->convertToInvoiceLineItem($o, $onDemandDeliveryProduct), $orders);

        $isDefaultExport = '_api_/invoice_line_items/export_get_collection' === $operationName;
        $isOdooExport = '_api_/invoice_line_items/export/odoo_get_collection' === $operationName;

        if ($isDefaultExport || $isOdooExport) {

            // The Odoo export feeds accounting entries, so orders with nothing
            // left to invoice (restaurant orders already settled via Stripe
            // Connect) are left out of it, and not marked as "already exported".
            // The standard export keeps them: its "Paid" column is precisely
            // what Stripe Connect already settled, so dropping those rows would
            // leave that column empty.
            $exportedOrders = [];
            $exportedLineItems = [];
            foreach ($invoiceLineItems as $i => $lineItem) {
                if ($isDefaultExport || $lineItem->needsInvoicing) {
                    $exportedOrders[] = $orders[$i];
                    $exportedLineItems[] = $lineItem;
                }
            }

            $request = $this->requestStack->getCurrentRequest();
            $requestId = $request->headers->get('X-Request-ID');

            // Downloading a spreadsheet is not necessarily the same as issuing
            // the invoices: admins can opt out of recording the export, so that
            // the orders keep showing up as "not invoiced" until the real run
            if ($request->query->getBoolean('markAsExported', true)) {

                $exportCommand = new ExportCommand(
                    $this->security->getUser(),
                    $requestId,
                );
                $exportCommand->addOrders($exportedOrders);

                $this->entityManager->persist($exportCommand);
                $this->entityManager->flush();
            }

            return $exportedLineItems;
        }

        if ($data instanceof PaginatorInterface) {
            return new TraversablePaginator(
                new \ArrayIterator($invoiceLineItems),
                $data->getCurrentPage(),
                $data->getItemsPerPage(),
                $data->getTotalItems()
            );
        }

        return $invoiceLineItems;
    }

    private function preloadEntities(array $orders): void
    {
        $preloader = new EntityPreloader($this->entityManager);

        $orderItems = $preloader->preload($orders, 'items');
        $preloader->preload($orders, 'adjustments');

        $preloader->preload($orderItems, 'adjustments');
        $preloader->preload($orderItems, 'variant');

        $delivery = $preloader->preload($orders, 'delivery');
        $preloader->preload($delivery, 'store');
        $taskCollectionItems = $preloader->preload($delivery, 'items');
        $preloader->preload($taskCollectionItems, 'task');

        // Needed by InvoiceLineItemAmountCalculator to detect meal voucher payments
        $payments = $preloader->preload($orders, 'payments');
        $preloader->preload($payments, 'method');
    }

    private function convertToInvoiceLineItem(Order $order, ProductInterface $onDemandDeliveryProduct): InvoiceLineItem
    {
        $delivery = $order->getDelivery();
        $store = $delivery?->getStore();
        $restaurant = $store ? null : $order->getRestaurant();

        $organizationId = null;
        $organizationLegalName = null;

        if ($store) {
            $organizationId = sprintf('/api/stores/%d', $store->getId());
            $organizationLegalName = $store->getLegalName() ?? $store->getName();
        } elseif ($restaurant) {
            $organizationId = sprintf('/api/restaurants/%d', $restaurant->getId());
            $organizationLegalName = $restaurant->getLegalName() ?? $restaurant->getName();
        }

        $request = $this->requestStack->getCurrentRequest();
        $requestId = $request->headers->get('X-Request-ID');

        $invoiceId = sprintf('%s-%s',
            $requestId,
            substr(hash('sha256', $organizationId ?? 0), 0, 7)
        );

        $invoiceDate = new \DateTime();

        $product = '';

        $description = '';

        $orderDate = $order->getShippingTimeRange()?->getUpper() ?? $order->getCreatedAt();

        $descriptionParts = [];

        if ($delivery && $store) {
            $product = $onDemandDeliveryProduct->getName();
            $descriptionParts[] = $onDemandDeliveryProduct->getName();

            if ($this->packageDeliveryUiPriceBreakdownEnabled) {
                /** @var OrderItemInterface $item */
                foreach ($order->getItems() as $item) {
                    $productVariant = $item->getVariant();

                    $parts = [];
                    $adjustments = array_merge(
                        // MENU_ITEM_MODIFIER_ADJUSTMENT is not used for package delivery orders since ~v3.42; next line should not be needed in some time
                        $item->getAdjustmentsSorted(AdjustmentInterface::MENU_ITEM_MODIFIER_ADJUSTMENT)->toArray(),
                        $item->getAdjustmentsSorted(AdjustmentInterface::ORDER_ITEM_PACKAGE_DELIVERY_CALCULATED_ADJUSTMENT)->toArray(),
                        $item->getAdjustmentsSorted(AdjustmentInterface::ORDER_ITEM_PACKAGE_DELIVERY_MANUAL_SUPPLEMENT_ADJUSTMENT)->toArray()
                    );
                    
                    foreach ($adjustments as $adjustment) {
                        $parts[] = sprintf('%s: %s',
                            $adjustment->getLabel(),
                            $this->priceFormatter->formatWithSymbol($adjustment->getAmount())
                        );
                    }

                    if (count($parts) > 0) {
                        $descriptionParts[] = sprintf('%s: %s',
                            $productVariant->getName(),
                            implode(', ', $parts)
                        );
                    } else {
                        $descriptionParts[] = $productVariant->getName();
                    }
                }
            } else {
                $descriptionParts = array_merge($descriptionParts, $this->legacyDescription($order, $delivery));
            }
        } elseif ($restaurant) {
            $product = $this->translator->trans('adminDashboard.invoicing.line_item.product.restaurant_order', [], 'messages');
            $descriptionParts[] = $restaurant->getName();

            /** @var OrderItemInterface $item */
            foreach ($order->getItems() as $item) {
                $productVariant = $item->getVariant();

                $descriptionParts[] = sprintf('%s x%d',
                    $productVariant->getName(),
                    $item->getQuantity()
                );
            }
        }

        // A delivery we do for a contractor coop: the invoice tells it which of its orders this is
        $contractorOrderNumber = $delivery?->getMetadata()[SubcontractRequest::DELIVERY_ORDER_NUMBER_METADATA] ?? null;
        if (count($descriptionParts) > 0 && is_string($contractorOrderNumber) && '' !== $contractorOrderNumber) {
            $descriptionParts[] = $this->translator->trans('adminDashboard.invoicing.line_item.contractor_order_number', [
                '%number%' => $contractorOrderNumber,
            ], 'messages');
        }

        if (count($descriptionParts) > 0) {
            $descriptionParts[] = Carbon::instance($orderDate)->locale($this->locale)->isoFormat('L');

            $description = sprintf('%s (%s)',
                implode(' - ', $descriptionParts),
                $this->translator->trans('adminDashboard.invoicing.line_item.order_number', [
                    '%number%' => $order->getNumber(),
                ], 'messages')
            );

            // Remove special characters (emojis, etc.) from the description
            // See https://symbl.cc/en/unicode-table/ for a list of Unicode ranges
            $description = preg_replace('/[\x{2600}-\x{27FF}\x{10000}-\x{10FFFF}]/u', '', $description);
        }

        $exports = $order->getExports()->map(fn($export) => $export->getExportCommand())->toArray();

        $amounts = $this->amountCalculator->compute($order, $restaurant);

        return new InvoiceLineItem(
            sprintf('%s-%d', $invoiceId, $order->getId()),
            $invoiceId,
            $invoiceDate,
            $organizationId,
            $organizationLegalName,
            $this->settingsManager->get('accounting_account') ?? '',
            $product,
            $order->getId(),
            $order->getNumber(),
            $order->getState(),
            $orderDate,
            $description,
            $amounts->subTotal,
            $amounts->tax,
            $amounts->total,
            $amounts->paid,
            $amounts->unpaid,
            $order->getAdjustmentsTotal(AdjustmentInterface::TIP_ADJUSTMENT),
            $exports,
            $amounts->needsInvoicing
        );
    }

    /**
     * @return string[]
     */
    private function legacyDescription(OrderInterface $order, Delivery $delivery): array
    {
        $deliveryItem = $order->getItems()->first();

        if (false === $deliveryItem) {
            return [];
        }

        $descriptionParts = [];

        if (1 === count($order->getItems())) {
            // either legacy format (order created before price breakdown is introduced)
            // or arbitrary price
            // or price breakdown format

            $productVariant = $deliveryItem->getVariant();

            if ($this->isPriceBreakdownProductVariant($productVariant)) {
                $descriptionParts[] = $this->productVariantFactory->generateLegacyProductVariantName($delivery);
            } else {
                // legacy format
                // or arbitrary price
                $descriptionParts[] = $productVariant->getName();
            }
        } else {
            // price breakdown format
            $descriptionParts[] = $this->productVariantFactory->generateLegacyProductVariantName($delivery);
        }

        foreach ($delivery->getTasks() as $task) {
            $clientName = $task->getAddress()->getName();

            $descriptionParts[] = sprintf('%s: %s',
                $this->translator->trans(sprintf('task.type.%s', $task->getType())),
                $clientName ?: $task->getAddress()->getStreetAddress());
        }

        return $descriptionParts;
    }

    private function isPriceBreakdownProductVariant(ProductVariantInterface $productVariant): bool
    {
        return str_contains($productVariant->getName(), $this->translator->trans('pricing.variant.order_supplement'))
            || str_contains($productVariant->getName(), $this->translator->trans('pricing.variant.pickup_point'))
            || str_contains($productVariant->getName(), $this->translator->trans('pricing.variant.dropoff_point'));
    }
}
