<?php

namespace AppBundle\Controller;

use AppBundle\Controller\Utils\AccessControlTrait;
use AppBundle\Controller\Utils\DeliveryTrait;
use AppBundle\Controller\Utils\InjectAuthTrait;
use AppBundle\Entity\Address;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\DeliveryFormSubmission;
use AppBundle\Entity\Sylius\OrderRepository;
use AppBundle\Entity\Sylius\PricingRulesBasedPrice;
use AppBundle\Form\Checkout\CheckoutPayment;
use AppBundle\Form\Checkout\CheckoutPaymentType;
use AppBundle\Form\DeliveryEmbedFlow;
use AppBundle\Form\DeliveryEmbedType;
use AppBundle\Pricing\PricingManager;
use AppBundle\Service\OrderManager;
use AppBundle\Sylius\Order\OrderInterface;
use AppBundle\Sylius\Order\OrderFactory;
use Doctrine\ORM\EntityManagerInterface;
use Nucleos\UserBundle\Util\Canonicalizer as CanonicalizerInterface;
use Hashids\Hashids;
use libphonenumber\PhoneNumber;
use Sylius\Component\Order\Processor\OrderProcessorInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/{_locale}', requirements: ['_locale' => '%locale_regex%'])]
class EmbedController extends AbstractController
{
    use AccessControlTrait;
    use InjectAuthTrait;
    use DeliveryTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RepositoryInterface $customerRepository,
        private readonly FactoryInterface $customerFactory,
        private readonly TranslatorInterface $translator,
        private readonly FormFactoryInterface $formFactory)
    {
    }

    protected function getDeliveryRoutes()
    {
        return [];
    }

    private function doCreateDeliveryForm(Request $request, bool $readRequest = true): FormInterface
    {
        $deliveryForm = $this->getDeliveryForm($request);

        $options = [
            'with_weight'      => $deliveryForm->getWithWeight(),
            'with_time_slot'   => $deliveryForm->getTimeSlot(),
            'with_package_set' => $deliveryForm->getPackageSet(),
        ];

        // When a store is configured on the form, the deliveries it creates are
        // attached to it instead of staying standalone. Forms without a store
        // keep the previous behaviour.
        $delivery = $deliveryForm->createDelivery();

        if ($readRequest) {
            if ($d = $this->getDeliveryFromRequest($request)) {
                $delivery = $d;
            }
        }

        return $this->formFactory->createNamed('delivery', DeliveryEmbedType::class, $delivery, $options);
    }

    private function findOrCreateCustomer($email, PhoneNumber $telephone, CanonicalizerInterface $canonicalizer)
    {
        $customer = $this->customerRepository
            ->findOneBy([
                'emailCanonical' => $canonicalizer->canonicalize($email)
            ]);

        if (!$customer) {
            $customer = $this->customerFactory->createNew();

            $customer->setEmail($email);
            $customer->setEmailCanonical($canonicalizer->canonicalize($email));
        }

        // Make sure to use setTelephone(),
        // so that it converts PhoneNumber to ISO string
        $customer->setTelephone($telephone);

        return $customer;
    }

    private function decode($hashid)
    {
        $hashids = new Hashids($this->getParameter('secret'), 12);

        $decoded = $hashids->decode($hashid);

        if (count($decoded) !== 1) {
            throw new BadRequestHttpException(sprintf('Hashid "%s" could not be decoded', $hashid));
        }

        $id = current($decoded);
        $deliveryForm = $this->entityManager->getRepository(DeliveryForm::class)->find($id);

        if (null === $deliveryForm) {
            throw $this->createNotFoundException(sprintf('DeliveryForm #%d does not exist', $id));
        }

        return $deliveryForm;
    }

    #[Route(path: '/embed/delivery/start', name: 'embed_delivery_start_legacy')]
    public function deliveryStartLegacyAction()
    {
        $qb = $this->entityManager
            ->getRepository(DeliveryForm::class)
            ->createQueryBuilder('df');

        $qb->orderBy('df.id', 'ASC');
        $qb->setMaxResults(1);

        $deliveryForm = $qb->getQuery()->getOneOrNullResult();

        if (!$deliveryForm) {
            throw $this->createNotFoundException();
        }

        $hashids = new Hashids($this->getParameter('secret'), 12);

        return $this->forward('AppBundle\Controller\EmbedController::deliveryStartAction', [
            'hashid'  => $hashids->encode($deliveryForm->getId()),
        ]);
    }

    #[Route(path: '/forms/{hashid}', name: 'embed_delivery_start')]
    public function deliveryStartAction($hashid, Request $request,
        DeliveryEmbedFlow $flow,
        PricingManager $pricingManager,
        EntityManagerInterface $entityManager)
    {
        if ($this->container->has('profiler')) {
            $this->container->get('profiler')->disable();
        }

        $deliveryForm = $this->getDeliveryForm($request);

        $flow->setDeliveryForm($deliveryForm);
        // A fresh Delivery: the flow replays the data of every previous step
        // onto it when it binds.
        $flow->bind($deliveryForm->createDelivery());

        $form = $flow->createForm();

        if ($flow->isValid($form)) {

            $flow->saveCurrentStepData($form);

            if ($flow->nextStep()) {

                // Redirect rather than render, so that every step gets its own
                // URL and a refresh does not resubmit the step.
                return $this->redirectToRoute('embed_delivery_start', [
                    'hashid' => $hashid,
                    'data'   => $flow->getStorage()->getHashid(),
                    'step'   => $flow->getCurrentStepNumber(),
                ]);
            }

            $delivery = $flow->getFormData();

            $price = $pricingManager->getPrice($delivery, $deliveryForm->getPricingRuleSet());

            if (null === $price) {

                $message = $this->translator->trans('delivery.price.error.priceCalculation', [], 'validators');
                $form->addError(new FormError($message));

            } else {

                $submission = $flow->getStorage()->getSubmission();
                $submissionHashid = $flow->getStorage()->getHashid();

                // Capture the payload before reset(), which drops the step data
                // through the storage.
                $data = $this->mergeStepData($flow);

                $flow->reset();

                $submission->setData(serialize($data));
                $submission->setPrice($price);
                $submission->setFlowData(null);

                $entityManager->flush();

                return $this->redirectToRoute('embed_delivery_summary', [
                    'hashid' => $hashid,
                    'data' => $submissionHashid,
                ]);
            }
        }

        return $this->render('embed/delivery/start.html.twig', [
            'form' => $form->createView(),
            'flow' => $flow,
            'hashid' => $hashid,
            'steps' => $this->breadcrumbSteps($flow, $flow->getCurrentStepNumber()),
            'delivery_form' => $deliveryForm,
        ]);
    }

    /**
     * Flattens the per-step payloads into the single "delivery[...]" array the
     * summary page replays through DeliveryEmbedType.
     *
     * array_replace_recursive, not array_merge_recursive: the latter turns
     * scalars sharing a key into arrays, which would corrupt the task data.
     */
    private function mergeStepData(DeliveryEmbedFlow $flow): array
    {
        $merged = [];

        foreach ($flow->getStepData() as $stepData) {
            $merged = array_replace_recursive($merged, $stepData);
        }

        return $merged;
    }

    /**
     * An icon per breadcrumb step, so that narrow screens can show those
     * instead of the labels, which do not fit side by side.
     */
    private const BREADCRUMB_ICONS = [
        'embed.step.itinerary'      => 'lucide:map-pin',
        'embed.step.packages'       => 'lucide:package',
        'embed.step.contact'        => 'lucide:user',
        'embed.breadcrumb.summary'  => 'lucide:receipt',
        'embed.breadcrumb.confirm'  => 'lucide:circle-check',
    ];

    /**
     * The steps shown in the breadcrumb: the flow's own steps, minus the
     * skipped ones, followed by the summary and confirmation pages, which are
     * not part of the flow.
     *
     * $currentStepNumber is the step being shown, or 0 once the flow is behind
     * us and the summary page is showing.
     *
     * @return array<int, array{label: string, icon: string|null, done: bool, current: bool}>
     */
    private function breadcrumbSteps(DeliveryEmbedFlow $flow, int $currentStepNumber): array
    {
        $onSummary = 0 === $currentStepNumber;
        $steps = [];

        foreach ($flow->getSteps() as $step) {
            // Skipping is normally evaluated while binding; on the summary page
            // there is no bound flow, so evaluate it here.
            $step->evaluateSkipping(max($currentStepNumber, 1), $flow);

            if ($step->isSkipped()) {
                continue;
            }

            $label = (string) $step->getLabel();

            $steps[] = [
                'label' => $label,
                'icon' => self::BREADCRUMB_ICONS[$label] ?? null,
                'done' => $onSummary || $step->getNumber() <= $currentStepNumber,
                'current' => !$onSummary && $step->getNumber() === $currentStepNumber,
            ];
        }

        // The flow ends once the delivery is priced; these two are plain pages.
        $steps[] = [
            'label' => 'embed.breadcrumb.summary',
            'icon' => self::BREADCRUMB_ICONS['embed.breadcrumb.summary'],
            'done' => $onSummary,
            'current' => $onSummary,
        ];
        $steps[] = [
            'label' => 'embed.breadcrumb.confirm',
            'icon' => self::BREADCRUMB_ICONS['embed.breadcrumb.confirm'],
            'done' => false,
            'current' => false,
        ];

        return $steps;
    }

    #[Route(path: '/forms/{hashid}/summary', name: 'embed_delivery_summary')]
    public function deliverySummaryAction($hashid, Request $request,
        DeliveryEmbedFlow $flow,
        OrderRepository $orderRepository,
        OrderManager $orderManager,
        OrderFactory $orderFactory,
        PricingManager $pricingManager,
        EntityManagerInterface $objectManager,
        CanonicalizerInterface $canonicalizer,
        OrderProcessorInterface $orderProcessor)
    {
        if ($this->container->has('profiler')) {
            $this->container->get('profiler')->disable();
        }

        $submission = $this->getDeliverySubmissionFromRequest($request);

        // An incomplete submission is a wizard still in progress: it has no
        // price yet and its data holds an empty payload.
        if (null === $submission || !$submission->isComplete()) {

            return $this->redirectToRoute('embed_delivery_start', ['hashid' => $hashid]);
        }

        // Only used to render the breadcrumb; the summary page itself is not a
        // step of the flow.
        $flow->setDeliveryForm($this->getDeliveryForm($request));
        $steps = $this->breadcrumbSteps($flow, 0);

        $form = $this->doCreateDeliveryForm($request);

        $formData = unserialize($submission->getData());

        $price = $submission->getPrice();

        $form->submit($formData);

        if ($form->isSubmitted() && $form->isValid()) {

            $delivery = $form->getData();

            if ($request->isMethod('POST')) {

                $hashidsForOrder = new Hashids($this->getParameter('secret'), 16);

                if (!$request->query->has('order')) {

                    return $this->redirectToRoute('embed_delivery_start', ['hashid' => $hashid]);
                }

                $decoded = $hashidsForOrder->decode($request->query->get('order'));

                if (count($decoded) !== 1) {

                    return $this->redirectToRoute('embed_delivery_start', ['hashid' => $hashid]);
                }

                $orderId = current($decoded);

                $order = $orderRepository->findCartById($orderId);

                if (null === $order) {

                    return $this->redirectToRoute('embed_delivery_start', ['hashid' => $hashid]);
                }

                $checkoutPayment = new CheckoutPayment($order);
                $paymentForm = $this->createForm(CheckoutPaymentType::class, $checkoutPayment, [
                    'csrf_protection' => false,
                ]);

                $paymentForm->handleRequest($request);

                if ($paymentForm->isSubmitted() && $paymentForm->isValid()) {

                    $data = [
                        'stripeToken' => $paymentForm->get('stripePayment')->get('stripeToken')->getData()
                    ];

                    if ($paymentForm->has('paymentMethod')) {
                        $data['mercadopagoPaymentMethod'] = $paymentForm->get('paymentMethod')->getData();
                    }
                    if ($paymentForm->has('installments')) {
                        $data['mercadopagoInstallments'] = $paymentForm->get('installments')->getData();
                    }

                    if (null === $order->getDelivery()) {
                        $order->setDelivery($delivery);
                    }

                    // Keep a copy of the payments before trying authorization
                    $payments = $order->getPayments()->filter(
                        fn (PaymentInterface $payment): bool => $payment->getState() === PaymentInterface::STATE_CART);

                    $orderManager->checkout($order, $data);
                    $objectManager->flush();

                    $failedPayments = $payments->filter(
                        fn (PaymentInterface $payment): bool => $payment->getState() === PaymentInterface::STATE_FAILED);

                    if (count($failedPayments) > 0) {
                        $errors = $failedPayments->map(fn (PaymentInterface $payment): string => $payment->getLastError());
                        $error = implode("\n", $errors->toArray());

                        return $this->render('embed/delivery/summary.html.twig', [
                            'hashid' => $hashid,
                            'steps' => $steps,
                            'delivery' => $delivery,
                            'price' => $price,
                            'price_excluding_tax' => ($order->getTotal() - $order->getTaxTotal()),
                            'form' => $paymentForm->createView(),
                            'order' => $order,
                            'error' => $error,
                            'submission_hashid' => $request->query->get('data'),
                        ]);
                    }

                    $this->addFlash(
                        'embed_delivery',
                        $this->translator->trans('embed.delivery.confirm_message')
                    );

                    $hashids = new Hashids($this->getParameter('secret'), 8);

                    return $this->redirectToRoute('public_order', [
                        'hashid' => $hashids->encode($order->getId())
                    ]);
                } else {
                    return $this->render('embed/delivery/summary.html.twig', [
                        'hashid' => $hashid,
                        'steps' => $steps,
                        'delivery' => $delivery,
                        'price' => $price,
                        'price_excluding_tax' => ($order->getTotal() - $order->getTaxTotal()),
                        'form' => $paymentForm->createView(),
                        'order' => $order,
                        'submission_hashid' => $request->query->get('data'),
                    ]);
                }
            }

            $email     = $form->get('email')->getData();
            $telephone = $form->get('telephone')->getData();

            $customer = $this->findOrCreateCustomer($email, $telephone, $canonicalizer);
            $order    = $orderFactory->createForDelivery($delivery, $customer, false);
            $pricingManager->processDeliveryOrder($order, [$pricingManager->getCustomProductVariant($delivery, new PricingRulesBasedPrice($price))]);

            $checkoutPayment = new CheckoutPayment($order);
            $paymentForm = $this->createForm(CheckoutPaymentType::class, $checkoutPayment, [
                'csrf_protection' => false,
            ]);

            if ($billingAddress = $form->get('billingAddress')->getData()) {
                $this->setBillingAddress($order, $billingAddress);
            }

            $orderProcessor->process($order);

            $objectManager->persist($order);
            $objectManager->flush();

            return $this->render('embed/delivery/summary.html.twig', [
                'hashid' => $hashid,
                'steps' => $steps,
                'delivery' => $delivery,
                'price' => $price,
                'price_excluding_tax' => ($order->getTotal() - $order->getTaxTotal()),
                'form' => $paymentForm->createView(),
                'order' => $order,
                'submission_hashid' => $request->query->get('data'),
            ]);
        }
    }

    private function setBillingAddress(OrderInterface $order, Address $address)
    {
        if (null !== $address->getCompany() || null !== $address->getStreetAddress()) {
            $order->setBillingAddress($address);
        }
    }

    private function getDeliveryForm(Request $request): ?DeliveryForm
    {
        return $this->decode($request->get('hashid'));
    }

    private function getDeliveryFromRequest(Request $request): ?Delivery
    {
        $submission = $this->getDeliverySubmissionFromRequest($request);

        if (null === $submission) {

            return null;
        }

        $form = $this->doCreateDeliveryForm($request, false);
        $formData = unserialize($submission->getData());

        $form->submit($formData);

        if ($form->isSubmitted() && $form->isValid()) {

            return $form->getData();
        }

        return null;
    }

    private function getDeliverySubmissionFromRequest(Request $request): ?DeliveryFormSubmission
    {
        $hashids = new Hashids($this->getParameter('secret'), 12);

        if (!$request->query->has('data')) {

            return null;
        }

        $decoded = $hashids->decode($request->query->get('data'));

        if (count($decoded) !== 1) {

            return null;
        }

        $submissionId = current($decoded);

        return $this->entityManager
            ->getRepository(DeliveryFormSubmission::class)
            ->find($submissionId);
    }
}
