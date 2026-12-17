<?php

namespace Tests\AppBundle\Service;

use AppBundle\Entity\Delivery\PricingRule;
use AppBundle\Entity\Delivery\PricingRuleSet;
use AppBundle\Service\PricingRuleSetManager;
use AppBundle\Sylius\Product\ProductOptionValueFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class PricingRuleSetManagerCreateProductOptionValuesTest extends TestCase
{
    use ProphecyTrait;

    private $productOptionValueFactory;
    private PricingRuleSetManager $pricingRuleSetManager;

    public function setUp(): void
    {
        $this->productOptionValueFactory = $this->prophesize(ProductOptionValueFactory::class);

        $this->pricingRuleSetManager = new PricingRuleSetManager(
            $this->prophesize(EntityManagerInterface::class)->reveal(),
            $this->productOptionValueFactory->reveal()
        );
    }

    private function rule(string $expression, ?string $nameInput): PricingRule
    {
        $rule = new PricingRule();
        $rule->setExpression($expression);
        $rule->setPrice('250');
        $rule->setNameInput($nameInput);

        return $rule;
    }

    public function testANameIsRecreatedForEachNamedRule()
    {
        $ruleSet = new PricingRuleSet();
        $ruleSet->setName('Copy of Prices');

        $named = $this->rule('weight > 5000', 'Heavy parcel');
        $padded = $this->rule('distance > 5000', '  Far away  ');

        $ruleSet->addRule($named);
        $ruleSet->addRule($padded);

        $this->productOptionValueFactory
            ->createForPricingRule(Argument::cetera())
            ->willReturn([]);

        $this->pricingRuleSetManager->createProductOptionValues($ruleSet);

        $this->productOptionValueFactory
            ->createForPricingRule($named, 'Heavy parcel')
            ->shouldHaveBeenCalledTimes(1);
        $this->productOptionValueFactory
            ->createForPricingRule($padded, 'Far away')
            ->shouldHaveBeenCalledTimes(1);
    }

    public function testARuleWithoutANameIsLeftAlone()
    {
        $ruleSet = new PricingRuleSet();
        $ruleSet->setName('Copy of Prices');

        $ruleSet->addRule($this->rule('weight > 5000', null));
        $ruleSet->addRule($this->rule('distance > 5000', '   '));

        $this->pricingRuleSetManager->createProductOptionValues($ruleSet);

        $this->productOptionValueFactory
            ->createForPricingRule(Argument::cetera())
            ->shouldNotHaveBeenCalled();
    }
}
