<?php

namespace AppBundle\Validator\Constraints;

use AppBundle\Entity\Delivery;
use AppBundle\Entity\Store;
use AppBundle\ExpressionLanguage\DeliveryExpressionLanguageVisitor;
use AppBundle\ExpressionLanguage\ExpressionLanguage;
use AppBundle\Security\TokenStoreExtractor;
use AppBundle\Service\RoutingInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class CheckDeliveryValidator extends ConstraintValidator
{
    public function __construct(
        private readonly TokenStoreExtractor $storeExtractor,
        private readonly ExpressionLanguage $expressionLanguage,
        private readonly DeliveryExpressionLanguageVisitor $deliveryExpressionLanguageVisitor,
        private readonly RoutingInterface $routing,
    )
    {
    }

    public function validate($object, Constraint $constraint)
    {
        if (!$object instanceof Delivery) {
            throw new \InvalidArgumentException(sprintf('$object should be an instance of %s', Delivery::class));
        }

        // TODO Also resolve store from getStore() method
        $tokenStore = $this->storeExtractor->extractStore();
        $deliveryStore = $object->getStore();

        if (null === $tokenStore && null === $deliveryStore) {
            $this->context->buildViolation($constraint->noStoreMessage)
                ->atPath('store')
                ->addViolation();

            return;
        }

        // TODO For Woopit the preference is to get the checkExpression from getStore() instead of extractStore()
        // When the token and the payload point to two different stores, both perimeters must be satisfied.
        $expressions = $this->getCheckExpressions($tokenStore, $deliveryStore);

        if (0 === count($expressions)) {
            return;
        }

        // Only pay for the routing round-trip when there is an expression to evaluate,
        // as the expression language exposes the delivery's distance.
        // Note that the distance is recomputed on persist anyway, by TaskCollectionSubscriber.
        if (null === $object->getDistance()) {
            $coords = array_map(fn ($task) => $task->getAddress()->getGeo(), $object->getTasks('not task.isCancelled()'));
            $distance = $this->routing->getDistance(...$coords);

            $object->setDistance(ceil($distance));
        }

        $values = $this->deliveryExpressionLanguageVisitor->toExpressionLanguageValues($object);

        foreach ($expressions as $expression) {
            if (!$this->expressionLanguage->evaluate($expression, $values)) {
                $this->context->buildViolation($constraint->outOfBoundsMessage)
                    ->atPath('items')
                    ->addViolation();

                // One violation is enough, they all carry the same message.
                return;
            }
        }
    }

    /**
     * @return string[] The distinct check expressions to satisfy.
     */
    private function getCheckExpressions(?Store $tokenStore, ?Store $deliveryStore): array
    {
        $expressions = [];

        foreach ([$tokenStore, $deliveryStore] as $store) {
            if (null === $store) {
                continue;
            }

            $expression = $store->getCheckExpression();
            if (null !== $expression && !in_array($expression, $expressions, true)) {
                $expressions[] = $expression;
            }
        }

        return $expressions;
    }
}
