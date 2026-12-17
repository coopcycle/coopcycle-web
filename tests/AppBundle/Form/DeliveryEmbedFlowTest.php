<?php

namespace Tests\AppBundle\Form;

use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\PackageSet;
use AppBundle\Form\DeliveryEmbedContactType;
use AppBundle\Form\DeliveryEmbedFlow;
use AppBundle\Form\DeliveryEmbedItineraryType;
use AppBundle\Form\DeliveryEmbedPackagesType;
use Craue\FormFlowBundle\Storage\DataManagerInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * The steps a customer walks through on the embedded delivery form, and which
 * of them the form's configuration leaves out.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/4859
 */
class DeliveryEmbedFlowTest extends TestCase
{
    use ProphecyTrait;

    private function createFlow(DeliveryForm $deliveryForm): DeliveryEmbedFlow
    {
        $flow = new DeliveryEmbedFlow($this->prophesize(DataManagerInterface::class)->reveal());
        $flow->setDeliveryForm($deliveryForm);

        return $flow;
    }

    /**
     * Skipping is normally evaluated while binding, which needs a request; the
     * steps' own closures can be exercised directly.
     */
    private function skippedSteps(DeliveryEmbedFlow $flow): array
    {
        $skipped = [];

        foreach ($flow->getSteps() as $step) {
            $step->evaluateSkipping(1, $flow);

            if ($step->isSkipped()) {
                $skipped[] = (string) $step->getLabel();
            }
        }

        return $skipped;
    }

    public function testStepsAreOneFormTypeEach()
    {
        $flow = $this->createFlow(new DeliveryForm());

        $steps = $flow->getSteps();

        $this->assertCount(3, $steps);

        $this->assertSame('embed.step.itinerary', (string) $steps[0]->getLabel());
        $this->assertSame(DeliveryEmbedItineraryType::class, $steps[0]->getFormType());

        $this->assertSame('embed.step.packages', (string) $steps[1]->getLabel());
        $this->assertSame(DeliveryEmbedPackagesType::class, $steps[1]->getFormType());

        $this->assertSame('embed.step.contact', (string) $steps[2]->getLabel());
        $this->assertSame(DeliveryEmbedContactType::class, $steps[2]->getFormType());
    }

    public function testPackagesStepIsSkippedWithoutPackagesOrWeight()
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setWithWeight(false);

        $this->assertSame(
            ['embed.step.packages'],
            $this->skippedSteps($this->createFlow($deliveryForm))
        );
    }

    public function testPackagesStepIsKeptWhenAPackageSetIsConfigured()
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setWithWeight(false);
        $deliveryForm->setPackageSet(new PackageSet());

        $this->assertSame([], $this->skippedSteps($this->createFlow($deliveryForm)));
    }

    public function testPackagesStepIsKeptWhenAWeightIsAskedFor()
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setWithWeight(true);

        $this->assertSame([], $this->skippedSteps($this->createFlow($deliveryForm)));
    }

    /**
     * Craue ignores validation_groups set in a form type's configureOptions(),
     * so each step declares its own group in the steps config. Only the last
     * one adds "Default", which runs the entity-level constraints once the
     * Delivery is complete, right before it gets priced.
     */
    public function testEachStepValidatesItsOwnGroup()
    {
        $steps = $this->createFlow(new DeliveryForm())->getSteps();

        $this->assertSame(
            [DeliveryEmbedFlow::GROUP_ITINERARY],
            $steps[0]->getFormOptions()['validation_groups']
        );
        $this->assertSame(
            [DeliveryEmbedFlow::GROUP_PACKAGES],
            $steps[1]->getFormOptions()['validation_groups']
        );
        $this->assertSame(
            [DeliveryEmbedFlow::GROUP_CONTACT, 'Default'],
            $steps[2]->getFormOptions()['validation_groups']
        );
    }

    /**
     * The embedded form is served in iframes, where a CSRF token cannot be
     * relied upon. @see https://github.com/coopcycle/coopcycle-web/issues/735
     */
    public function testCsrfProtectionIsOffForEveryStep()
    {
        $flow = $this->createFlow(new DeliveryForm());

        $this->assertFalse($flow->getGenericFormOptions()['csrf_protection']);
    }
}
