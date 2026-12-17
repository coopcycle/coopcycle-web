<?php

namespace AppBundle\Serializer\JsonLd;

use ApiPlatform\Api\IriConverterInterface;
use ApiPlatform\JsonLd\Serializer\ItemNormalizer;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use AppBundle\Edenred\Client as EdenredClient;
use AppBundle\Service\GiftCard\GiftCardException;
use AppBundle\Service\GiftCard\GiftCardManager;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\LocalBusiness\AddressResolver;
use AppBundle\Entity\Sylius\Order;
use AppBundle\LoopEat\Client as LoopeatClient;
use AppBundle\LoopEat\Context as LoopeatContext;
use AppBundle\LoopEat\ContextInitializer as LoopeatContextInitializer;
use AppBundle\Payment\GatewayResolver;
use AppBundle\Sylius\Product\LazyProductVariantResolverInterface;
use AppBundle\Utils\DateUtils;
use AppBundle\Utils\OptionsPayloadConverter;
use AppBundle\Utils\PriceFormatter;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Bundle\PromotionBundle\Doctrine\ORM\PromotionCouponRepository;
use Sylius\Component\Order\Modifier\OrderItemQuantityModifierInterface;
use Sylius\Component\Order\Modifier\OrderModifierInterface;
use Sylius\Component\Order\Processor\OrderProcessorInterface;
use Sylius\Component\Product\Repository\ProductRepositoryInterface;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

class OrderNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public function __construct(
        private ItemNormalizer $normalizer,
        private ObjectNormalizer $objectNormalizer,
        private ChannelContextInterface $channelContext,
        private ProductRepositoryInterface $productRepository,
        private OptionsPayloadConverter $optionsPayloadConverter,
        private LazyProductVariantResolverInterface $variantResolver,
        private FactoryInterface $orderItemFactory,
        private OrderItemQuantityModifierInterface $orderItemQuantityModifier,
        private OrderModifierInterface $orderModifier,
        private IriConverterInterface $iriConverter,
        private PromotionCouponRepository $promotionCouponRepository,
        private OrderProcessorInterface $orderProcessor,
        private PriceFormatter $priceFormatter,
        private TranslatorInterface $translator,
        private LoopeatClient $loopeatClient,
        private LoopeatContextInitializer $loopeatContextInitializer,
        private GatewayResolver $paymentGatewayResolver,
        private EdenredClient $edenredClient,
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory,
        private readonly GiftCardManager $giftCardManager
        )
    {}

    private function giftCardErrorParameters(GiftCardException $e): array
    {
        $parameters = [];

        foreach ($e->getContext() as $key => $value) {
            $parameters[sprintf('%%%s%%', $key)] = $value;
        }

        return $parameters;
    }

    public function normalize($object, $format = null, array $context = array()): array|bool|string|int|float|null|\ArrayObject
    {
        // TODO Document why we use ObjectNormalizer for unsaved orders (?)
        // Answer: probably because API Platform normiliser does not work with order without an ID,
        // now we can work around it by applying TemporaryIdNormalizer for 'cart' group as well
        if (null === $object->getId() && !in_array('cart', $context['groups'])) {
            $data = $this->objectNormalizer->normalize($object, $format, $context);
        } else {

            // FIXME
            //
            // This is here to avoid errors like
            // > Unable to generate an IRI for "AppBundle\Entity\Address"
            //
            // 1/ The customer has a cart at restaurant A, with shippingAddress = null
            // 2/ The customer goes to restaurant B, and changes the address
            // 3/ The cart is not persisted, and shippingAddress.id = NULL

            $fixShippingAddress = false;

            $shippingAddress = $object->getShippingAddress();
            if (null !== $shippingAddress && null === $shippingAddress->getId()) {
                $object->setShippingAddress(null);
                $shippingAddressData = $this->objectNormalizer->normalize($shippingAddress, $format, $context);
                $fixShippingAddress = true;
            }

            // Since API Platform 2.7, IRIs for custom operations have changed
            // It means that when doing PUT /api/orders/{id}/accept, the @id will be /api/orders/{id}/accept, not /api/orders/{id} like before
            // In our JS code, we often override the state with the entire response
            // This custom code makes sure it works like before, by tricking IriConverter
            $context['operation'] = $this->resourceMetadataFactory->create(Order::class)->getOperation();

            $data = $this->normalizer->normalize($object, $format, $context);

            if ($fixShippingAddress) {
                $object->setShippingAddress($shippingAddress);
                $data['shippingAddress'] = $shippingAddressData;
            }
        }

        // What a gift card is covering, so clients can show "- 12,00 EUR"
        // without recomputing it. Note it does *not* appear in the totals:
        // a gift card changes who pays, never what the order costs.
        if (null !== $object->getGiftCard()) {
            $data['giftCard'] = $object->getGiftCard()->getCode();
            $data['giftCardAmount'] = $object->getGiftCardTotal();
        }

        $restaurant = $object->getRestaurant();

        if (null !== $restaurant && $restaurant->isLoopeatEnabled() && $restaurant->hasLoopEatCredentials()) {
            $data['loopeatContext'] = $this->loopeatContextInitializer->initialize($object);
        }

        // Suggest the customer to use reusable packaging via order payload
        if (null !== $restaurant &&
            $object->isEligibleToReusablePackaging() &&
            $restaurant->isDepositRefundOptin()) {

            $transKey = 'form.checkout_address.reusable_packaging_enabled.label';
            $packagingAmount = $object->getReusablePackagingAmount();

            $packagingPrice = '';
            if ($restaurant->isLoopeatEnabled()) {
                $transKey = 'form.checkout_address.reusable_packaging_loopeat_enabled.label';
            } elseif ($packagingAmount > 0) {
                $packagingPrice = sprintf('+ %s', $this->priceFormatter->formatWithSymbol($packagingAmount));
            } else {
                $packagingPrice = $this->translator->trans('basics.free');
            }

            // @see https://schema.org/docs/actions.html
            $enableReusablePackagingAction = [
                "@context" => "http://schema.org",
                "@type" => "EnableReusablePackagingAction",
                "actionStatus" => "PotentialActionStatus",
                "description" => $this->translator->trans($transKey, [ '%price%' => $packagingPrice ]),
            ];

            if ($restaurant->isLoopeatEnabled()) {
                $loopeatParams = [
                    'state' => $this->loopeatClient->createStateParamForOrder($object, $useDeepLink = true),
                ];
                if (isset($data['loopeatContext'])) {
                    $loopeatParams['required_credits_cents'] = $data['loopeatContext']->requiredAmount;
                }
                $enableReusablePackagingAction['loopeatOAuthUrl'] = $this->loopeatClient->getOAuthAuthorizeUrl($loopeatParams);
            }

            $data['potentialAction'] = [ $enableReusablePackagingAction ];
        }

        if (isset($context['is_web']) && $context['is_web']) {

            // Make sure the array is zero-indexed
            $data['items'] = array_values($data['items']);

            if (!$object->hasVendor()) {
                $data['vendor'] = null;
            } else {

                $vendor = $object->getVendor();
                $vendorConditions = $object->getVendorConditions();

                $fulfillmentMethods = [];
                foreach ($vendorConditions->getFulfillmentMethods() as $fulfillmentMethod) {
                    if ($fulfillmentMethod->isEnabled()) {
                        $fulfillmentMethods[] = $fulfillmentMethod->getType();
                    }
                }

                $vendorAddress = $vendor instanceof LocalBusiness
                    ? AddressResolver::resolveAddress($vendor)
                    : $vendor->getAddress();

                $data['vendor'] = [
                    'id' => $vendor->getId(),
                    'variableCustomerAmountEnabled' =>
                        $vendorConditions->getContract() !== null ? $vendorConditions->getContract()->isVariableCustomerAmountEnabled() : false,
                    'address' => [
                        'latlng' => [
                            $vendorAddress->getGeo()->getLatitude(),
                            $vendorAddress->getGeo()->getLongitude(),
                        ]
                    ],
                    'fulfillmentMethods' => $fulfillmentMethods,
                ];
            }

            $data['takeaway'] = $object->isTakeaway();
        }

        if (in_array('cart', $context['groups']) || in_array('order', $context['groups'])) {
            $data['invitation'] = null;

            if (null !== ($invitation = $object->getInvitation())) {
                $data['invitation'] = $invitation->getSlug();
            }
        }

        $data['paymentGateway'] = $this->paymentGatewayResolver->resolveForOrder($object);

        // Make sure the customer has *VALID* Edenred credentials
        if (array_key_exists('hasEdenredCredentials', $data) && true === $data['hasEdenredCredentials']) {
            $data['hasEdenredCredentials'] = $this->edenredClient->hasValidCredentials($object->getCustomer());
        }

        return $data;
    }

    public function supportsNormalization($data, $format = null, array $context = []): bool
    {
        return $this->normalizer->supportsNormalization($data, $format) && $data instanceof Order;
    }

    public function denormalize($data, $class, $format = null, array $context = array()): mixed
    {
        $order = $this->normalizer->denormalize($data, $class, $format, $context);

        $order->setChannel($this->channelContext->getChannel());

        if ($order->getState() === Order::STATE_CART && isset($data['promotionCoupon'])) {
            /** @phpstan-ignore method.notFound */
            if ($promotionCoupon = $this->promotionCouponRepository->findOneByCode($data['promotionCoupon'])) {
                $order->setPromotionCoupon($promotionCoupon);
                $this->orderProcessor->process($order);
            }
        }

        // Shaped like the coupon above, and applied at the same point in the
        // cart's life. An empty string detaches the card, which is how a
        // client takes one back off.
        if ($order->getState() === Order::STATE_CART && array_key_exists('giftCard', $data)) {

            if (empty($data['giftCard'])) {
                $order->setGiftCard(null);
                $this->orderProcessor->process($order);
            } else {
                try {
                    $order->setGiftCard($this->giftCardManager->findForOrder($data['giftCard'], $order));
                    $this->orderProcessor->process($order);
                } catch (GiftCardException $e) {
                    // Surfaced as a validation error rather than swallowed:
                    // a client that sent a code it believes is good needs to
                    // know which of the several reasons applied.
                    throw new BadRequestHttpException(
                        $this->translator->trans($e->getTranslationKey(), $this->giftCardErrorParameters($e))
                    );
                }
            }
        }

        if (isset($data['reusablePackagingEnabled'])) {
            $this->orderProcessor->process($order);
        }

        if (isset($data['items'])) {
            $orderItems = array_map(function ($item) {

                if (!isset($item['product'])) {
                    return null;
                }

                if (is_array($item['product']) && isset($item['product']['@id'])) {
                    $product = $this->iriConverter->getResourceFromIri($item['product']['@id']);
                } else {
                    $product = $this->productRepository->findOneByCode($item['product']);
                }

                if (!$product->hasOptions()) {
                    $productVariant = $this->variantResolver->getVariant($product);
                } else {
                    if (!$product->hasNonAdditionalOptions() && (!isset($item['options']) || empty($item['options']))) {
                        $productVariant = $this->variantResolver->getVariant($product);
                    } else {
                        $optionValues = $this->optionsPayloadConverter->convert($product, $item['options']);
                        $productVariant = $this->variantResolver->getVariantForOptionValues($product, $optionValues);
                    }
                }

                $orderItem = $this->orderItemFactory->createNew();
                $orderItem->setVariant($productVariant);
                $orderItem->setUnitPrice($productVariant->getPrice());

                $this->orderItemQuantityModifier->modify($orderItem, $item['quantity']);

                return $orderItem;

            }, $data['items']);

            $orderItems = array_filter($orderItems);

            if (count($orderItems) > 0) {
                $order->clearItems();
                foreach ($orderItems as $orderItem) {
                    $this->orderModifier->addToOrder($order, $orderItem);
                }
            }
        }

        // Legacy
        if (isset($data['shippedAt'])) {
            $shippingTimeRange = DateUtils::dateTimeToTsRange(new \DateTime($data['shippedAt']));
            $order->setShippingTimeRange($shippingTimeRange);
        }

        return $order;
    }

    public function supportsDenormalization($data, $type, $format = null, array $context = []): bool
    {
        if (isset($context['input'])) {
            return false;
        }

        return $this->normalizer->supportsDenormalization($data, $type, $format) && $type === Order::class;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            Order::class => false, // supports*() call result is NOT cached
        ];
    }
}
