<?php

namespace AppBundle\Entity\Delivery;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Action\NotFoundAction;
use AppBundle\Action\PricingRuleSet\Applications;
use AppBundle\Api\State\PricingRuleSetProcessor;
use AppBundle\Api\State\ValidationAwareRemoveProcessor;
use AppBundle\Validator\Constraints\PricingRuleSetDelete as AssertCanDelete;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

#[ApiResource(
    operations: [
        new Get(
            normalizationContext: ['groups' => ['pricing_rule_set:read']],
            security: "is_granted('ROLE_DISPATCHER') or is_granted('ROLE_COURIER')"
        ),
        new Put(
            normalizationContext: ['groups' => ['pricing_rule_set:read']],
            denormalizationContext: ['groups' => ['pricing_rule_set:write']],
            processor: PricingRuleSetProcessor::class,
        ),
        new Delete(
            validationContext: ['groups' => ['deleteValidation']],
            processor: ValidationAwareRemoveProcessor::class,
        ),
        new Get(
            uriTemplate: '/pricing_rule_sets/{id}/applications',
            controller: Applications::class,
            openapiContext: ['summary' => 'Get the objects to which this pricing rule set is applied'],
        ),
        new Post(
            normalizationContext: ['groups' => ['pricing_rule_set:read']],
            denormalizationContext: ['groups' => ['pricing_rule_set:write']],
            processor: PricingRuleSetProcessor::class,
        ),
        new GetCollection(
            normalizationContext: ['groups' => ['pricing_rule_set:read']],
            // Dispatchers can choose a rule set to price a delivery
            security: "is_granted('ROLE_DISPATCHER')",
            // A light list with ?properties[]=name, without the rules
            filters: ['pricing_rule_set.property_filter']
        ),
    ],
    security: "is_granted('ROLE_ADMIN')"
)]
#[AssertCanDelete(groups: ['deleteValidation'])]
class PricingRuleSet
{
    /**
     * @var int
     */
    #[Groups(['pricing_rule_set:read'])]
    protected $id;

    #[Assert\Valid]
    #[Groups(['pricing_rule_set:read', 'pricing_rule_set:write'])]
    protected $rules;

    #[Groups(['pricing_rule_set:read', 'pricing_rule_set:write'])]
    protected $name;

    #[Groups(['pricing_rule_set:read', 'pricing_rule_set:write'])]
    protected $strategy = 'find';

    #[Groups(['pricing_rule_set:read', 'pricing_rule_set:write'])]
    protected array $options = [];

    #[Groups(['pricing_rule_set:read'])]
    protected $matrices;

    public function __construct()
    {
        $this->rules = new ArrayCollection();
        $this->matrices = new ArrayCollection();
    }

    /**
     * @return Collection<int, PricingMatrix>
     */
    public function getMatrices()
    {
        return $this->matrices;
    }

    public function addMatrix(PricingMatrix $matrix)
    {
        if (!$this->matrices->contains($matrix)) {
            $matrix->setRuleSet($this);
            $this->matrices->add($matrix);
        }

        return $this;
    }

    public function removeMatrix(PricingMatrix $matrix)
    {
        $this->matrices->removeElement($matrix);

        return $this;
    }

    /**
     * Gets id.
     *
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    public function getName()
    {
        return $this->name;
    }

    public function setName($name)
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @return ArrayCollection<int,PricingRule>
     */
    public function getRules()
    {
        return $this->rules;
    }

    public function setRules($rules)
    {
        // Clear existing rules (this will trigger cascade deletion for orphaned rules)
        $this->rules->clear();

        // Add new rules and set the bidirectional relationship
        if ($rules instanceof \Traversable || is_array($rules)) {
            foreach ($rules as $rule) {
                $this->addRule($rule);
            }
        }

        return $this;
    }

    public function addRule(PricingRule $rule)
    {
        if (!$this->rules->contains($rule)) {
            $this->rules->add($rule);
            $rule->setRuleSet($this);
        }

        return $this;
    }

    public function removeRule(PricingRule $rule)
    {
        if ($this->rules->contains($rule)) {
            $this->rules->removeElement($rule);
            // No need to delete the rule itself - let Doctrine handle cascade deletion
        }

        return $this;
    }

    /**
     * @return mixed
     */
    public function getStrategy()
    {
        return $this->strategy;
    }

    /**
     * @param mixed $strategy
     *
     * @return self
     */
    public function setStrategy($strategy)
    {
        $this->strategy = $strategy;

        return $this;
    }

    public function duplicate(TranslatorInterface $translator)
    {
        $ruleSet = new self();

        $translatedName = $translator->trans('adminDashboard.pricing.copyOf', [
            '%rule_set_name%' => $this->getName(),
        ]);

        $ruleSet->setName($translatedName);

        // Copy the grids first: a rule generated from one has to point at the copy,
        // or saving the original grid would reach into this rule set as well
        $matrixCopies = new \SplObjectStorage();
        foreach ($this->getMatrices() as $matrix) {
            $matrixCopy = $matrix->duplicate();
            $ruleSet->addMatrix($matrixCopy);
            $matrixCopies[$matrix] = $matrixCopy;
        }

        $rules = new ArrayCollection();
        foreach ($this->getRules() as $rule) {
            // do not assign same rule reference
            $ruleCopy = clone $rule;

            // A rule's name lives in its product option values, which a copy does not
            // inherit (they belong to past orders of the original). Carry the name over
            // so that whoever saves the copy can recreate them.
            $ruleCopy->setNameInput($rule->getName());

            $matrix = $rule->getMatrix();
            if (null !== $matrix && isset($matrixCopies[$matrix])) {
                $ruleCopy->setMatrixCell(
                    $matrixCopies[$matrix],
                    $rule->getMatrixRowKey(),
                    $rule->getMatrixColumnKey()
                );
                $matrixCopies[$matrix]->addRule($ruleCopy);
            }

            $rules->add($ruleCopy);
        }
        $ruleSet->setRules($rules);

        $ruleSet->setStrategy($this->getStrategy());

        return $ruleSet;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function setOptions(array $options)
    {
        $this->options = $options;
    }

    public function hasOption(string $option)
    {
        return in_array($option, $this->options);
    }
}
