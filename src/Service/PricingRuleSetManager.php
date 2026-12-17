<?php

namespace AppBundle\Service;

use AppBundle\Entity\Contract;
use AppBundle\Entity\Delivery\PricingRule;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\Store;
use AppBundle\Entity\Task\RecurrenceRule;
use AppBundle\Sylius\Product\ProductOptionValueFactory;
use Doctrine\ORM\EntityManagerInterface;

class PricingRuleSetManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductOptionValueFactory $productOptionValueFactory,
    ) {
    }

    /**
     * @return mixed[]
     */
    public function getPricingRuleSetApplications(PricingRuleSet $pricingRuleSet) {
        /*
            Returns an array of entities related to the pricingRuleSet.
        */

        $contracts = [];
        foreach ($this->getContracts($pricingRuleSet) as $contract) {
            if (null !== $contract->getContractor()) {
                $contracts[] = $contract;
            }
        }

        $results = array_merge(
            $this->getStores($pricingRuleSet),
            $contracts,
            $this->getDeliveryForms($pricingRuleSet),
            $this->getRecurrenceRules($pricingRuleSet)
        );

        return $results;
    }

    /**
     * @return Contract[]
     */
    public function getContracts(PricingRuleSet $pricingRuleSet) {
        $repository = $this->entityManager->getRepository(Contract::class);
        $query = $repository->createQueryBuilder('c')
            ->andWhere('c.variableDeliveryPrice = :pricingRuleSet')
            ->orWhere('c.variableCustomerAmount = :pricingRuleSet')
            ->setParameter('pricingRuleSet', $pricingRuleSet)
            ->getQuery();
        return $query->getResult();
    }

    /**
     * @return Store[]
     */
    public function getStores(PricingRuleSet $pricingRuleSet) {
        return $this->entityManager->getRepository(Store::class)->findBy(['pricingRuleSet' => $pricingRuleSet]);
    }

    /**
     * Recurrence rules a dispatcher chose this rule set for;
     * deleting it would silently price their next orders with the store's one
     *
     * @return RecurrenceRule[]
     */
    public function getRecurrenceRules(PricingRuleSet $pricingRuleSet) {
        return $this->entityManager->getRepository(RecurrenceRule::class)->findBy(['pricingRuleSet' => $pricingRuleSet]);
    }

    /**
     * @return DeliveryForm[]]
     */
    public function getDeliveryForms(PricingRuleSet $pricingRuleSet) {
        return $this->entityManager->getRepository(DeliveryForm::class)->findBy(['pricingRuleSet' => $pricingRuleSet]);
    }

    /**
     * Gives the rules of a rule set that has just been duplicated their own product
     * option values, so that the names carry over to the copy: a cloned rule starts
     * with none, as the originals belong to past orders of the rule it was copied from.
     */
    public function createProductOptionValues(PricingRuleSet $pricingRuleSet): void
    {
        foreach ($pricingRuleSet->getRules() as $rule) {
            $name = $rule->getNameInput();

            if (null === $name || '' === trim($name)) {
                // No name to preserve; one is generated from the rule itself when an
                // order first uses it
                continue;
            }

            $this->productOptionValueFactory->createForPricingRule($rule, trim($name));
        }
    }

    public function updateProductOptionValues(PricingRule $pricingRule, ?string $name): void
    {
        $oldProductOptionValues = $pricingRule->getProductOptionValues();

        // Do not modify existing ProductOptionValues, create a new one for each change
        foreach ($oldProductOptionValues as $productOptionValue) {
            $productOptionValue->disable();
        }

        $this->productOptionValueFactory->createForPricingRule($pricingRule, $name);
    }
}
