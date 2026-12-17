<?php

namespace Tests\AppBundle\Form;

use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\Store;
use AppBundle\Form\EmbedSettingsType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @see https://github.com/coopcycle/coopcycle-web/issues/5432
 */
class EmbedSettingsTypeTest extends TestCase
{
    private function validate(DeliveryForm $deliveryForm): FormInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        // Only the children validateSettings() attaches errors to; the real
        // ones are EntityTypes, which need Doctrine.
        $form = Forms::createFormFactory()
            ->createBuilder(FormType::class, $deliveryForm, ['data_class' => DeliveryForm::class])
            ->add('store', TextType::class, ['mapped' => false])
            ->add('pricingRuleSet', TextType::class, ['mapped' => false])
            ->getForm();

        (new EmbedSettingsType($translator))->validateSettings(new FormEvent($form, $deliveryForm));

        return $form;
    }

    private function createStore(?PricingRuleSet $pricingRuleSet): Store
    {
        $store = new Store();
        $store->setName('Acme');
        $store->setPricingRuleSet($pricingRuleSet);

        return $store;
    }

    public function testOwnPricingRuleSetIsValid(): void
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setPricingRuleSet(new PricingRuleSet());

        $this->assertCount(0, $this->validate($deliveryForm)->getErrors(true));
    }

    public function testMissingOwnPricingRuleSetIsAnErrorOnTheField(): void
    {
        $form = $this->validate(new DeliveryForm());

        $this->assertCount(1, $form->get('pricingRuleSet')->getErrors());
        $this->assertCount(0, $form->get('store')->getErrors());
    }

    public function testInheritedPricingRuleSetIsValid(): void
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setStore($this->createStore(new PricingRuleSet()));

        $this->assertCount(0, $this->validate($deliveryForm)->getErrors(true));
    }

    public function testStoreWithoutPricingRuleSetIsAnErrorOnTheStore(): void
    {
        $deliveryForm = new DeliveryForm();
        // The form's own rule set does not count while inheriting
        $deliveryForm->setPricingRuleSet(new PricingRuleSet());
        $deliveryForm->setStore($this->createStore(null));

        $form = $this->validate($deliveryForm);

        $this->assertCount(1, $form->get('store')->getErrors());
        $this->assertCount(0, $form->get('pricingRuleSet')->getErrors());
    }

    public function testOverridingWithoutPricingRuleSetIsAnErrorOnTheField(): void
    {
        $deliveryForm = new DeliveryForm();
        $deliveryForm->setStore($this->createStore(new PricingRuleSet()));
        $deliveryForm->setOverridePricingRuleSet(true);

        $form = $this->validate($deliveryForm);

        $this->assertCount(1, $form->get('pricingRuleSet')->getErrors());
        $this->assertCount(0, $form->get('store')->getErrors());
    }
}
