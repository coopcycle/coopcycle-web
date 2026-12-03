<?php

namespace AppBundle\Form;

use AppBundle\Entity\DeliveryForm;
use AppBundle\Form\FlowStorage\DeliveryFormFlowStorage;
use Craue\FormFlowBundle\Form\FormFlow;
use Craue\FormFlowBundle\Form\FormFlowInterface;
use Craue\FormFlowBundle\Storage\DataManagerInterface;

/**
 * The multi-step form a customer walks through on the embedded delivery form.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/4859
 */
class DeliveryEmbedFlow extends FormFlow
{
    /**
     * Validation groups, one per step.
     *
     * Craue injects a "flow_deliveryEmbed_step<N>" group of its own and ignores
     * validation_groups set in a form type's configureOptions(). Declaring our
     * own named groups in the steps config means constraints can be attached to
     * a step without depending on Craue's generated group names.
     */
    public const GROUP_ITINERARY = 'embed_itinerary';
    public const GROUP_PACKAGES  = 'embed_packages';
    public const GROUP_CONTACT   = 'embed_contact';

    private ?DeliveryForm $deliveryForm = null;

    public function __construct(private readonly DataManagerInterface $embedDataManager)
    {
        parent::setDataManager($embedDataManager);

        // Keep the flow's state in the URL rather than in the session, so that
        // the form keeps working inside a third-party iframe.
        $this->setAllowRedirectAfterSubmit(true);
        // Jumping straight to an arbitrary step would skip validation of the
        // ones before it.
        $this->setAllowDynamicStepNavigation(false);
        // No file is ever uploaded through this form; this spares the data
        // manager a recursive walk over every step's payload on every request.
        $this->setHandleFileUploads(false);
        // The embedded form is served in iframes, where a CSRF token cannot be
        // relied upon. @see https://github.com/coopcycle/coopcycle-web/issues/735
        $this->setGenericFormOptions(['csrf_protection' => false]);
    }

    /**
     * Craue's extension replaces *all* method calls on every service tagged
     * craue.form.flow with those of the craue.form.flow definition, which would
     * silently swap our data manager back for the session-backed default. The
     * data manager is injected through the constructor instead, and this
     * override makes the container's call a no-op.
     *
     * @see \Craue\FormFlowBundle\DependencyInjection\CraueFormFlowExtension::process()
     */
    public function setDataManager(DataManagerInterface $dataManager)
    {
        parent::setDataManager($this->embedDataManager);
    }

    /**
     * Craue decides a flow has expired purely from the absence of stored data
     * for the submitted step. That check does not fit a flow whose state lives
     * in the URL: the very first POST necessarily has nothing stored yet,
     * because the submission row is only created once a step validates. A
     * first-step POST with nothing stored is a fresh start -- which is also how
     * the homepage teaser hands off into this flow -- so drop the step key and
     * let Craue default to the first step.
     *
     * @see \Craue\FormFlowBundle\Form\FormFlow::bindFlow()
     */
    public function bind($formData)
    {
        $this->setInstanceId($this->determineInstanceId());

        $request = $this->getRequest();

        if (null !== $request && in_array($request->getMethod(), ['POST', 'PUT'], true)) {

            $submittedStep = $request->request->get($this->getFormStepKey());

            if (null !== $submittedStep
                && $this->getFirstStepNumber() === (int) $submittedStep
                && !$this->embedDataManager->exists($this)) {

                $request->request->remove($this->getFormStepKey());
            }
        }

        parent::bind($formData);
    }

    /**
     * The submission row is the flow instance, so there is nothing to randomise
     * -- and a random id would not survive the redirect between steps anyway.
     * Craue discards any instance id that is not a 10-character random string,
     * so this also keeps it from regenerating one on every request.
     */
    protected function determineInstanceId()
    {
        return 'embed';
    }

    /**
     * The form being filled in, which decides what the steps contain and
     * whether the packages step applies at all. Must be set before bind().
     */
    public function setDeliveryForm(DeliveryForm $deliveryForm): void
    {
        $this->deliveryForm = $deliveryForm;
    }

    public function getDeliveryForm(): ?DeliveryForm
    {
        return $this->deliveryForm;
    }

    /**
     * The per-step payloads, in step order, for merging into the final
     * submission. Exposes the protected parent method.
     *
     * @return array<int, array>
     */
    public function getStepData(): array
    {
        $data = $this->retrieveStepData();

        ksort($data);

        return $data;
    }

    public function getStorage(): DeliveryFormFlowStorage
    {
        /** @var DeliveryFormFlowStorage $storage */
        $storage = $this->embedDataManager->getStorage();

        return $storage;
    }

    protected function loadStepsConfig()
    {
        return [
            [
                'label' => 'embed.step.itinerary',
                'form_type' => DeliveryEmbedItineraryType::class,
                'form_options' => [
                    'validation_groups' => [self::GROUP_ITINERARY],
                    'with_time_slot' => $this->getTimeSlot(),
                ],
            ],
            [
                'label' => 'embed.step.packages',
                'form_type' => DeliveryEmbedPackagesType::class,
                'form_options' => [
                    'validation_groups' => [self::GROUP_PACKAGES],
                    'with_package_set' => $this->getPackageSet(),
                    'with_weight' => $this->getWithWeight(),
                ],
                'skip' => function ($estimatedCurrentStepNumber, FormFlowInterface $flow) {
                    return null === $this->getPackageSet() && !$this->getWithWeight();
                },
            ],
            [
                'label' => 'embed.step.contact',
                'form_type' => DeliveryEmbedContactType::class,
                'form_options' => [
                    // The last step also runs the entity-level constraints on
                    // the now complete Delivery, right before it gets priced.
                    'validation_groups' => [self::GROUP_CONTACT, 'Default'],
                ],
            ],
        ];
    }

    private function getTimeSlot()
    {
        return null !== $this->deliveryForm ? $this->deliveryForm->getTimeSlot() : null;
    }

    private function getPackageSet()
    {
        return null !== $this->deliveryForm ? $this->deliveryForm->getPackageSet() : null;
    }

    private function getWithWeight(): bool
    {
        return null !== $this->deliveryForm && (bool) $this->deliveryForm->getWithWeight();
    }
}
