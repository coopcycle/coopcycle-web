<?php

namespace AppBundle\Alice;

use Nelmio\Alice\Generator\GenerationContext;
use Nelmio\Alice\Generator\HydratorInterface;
use Nelmio\Alice\Generator\ResolvedFixtureSet;
use Nelmio\Alice\Generator\ValueResolverAwareInterface;
use Nelmio\Alice\Generator\ValueResolverInterface;
use Nelmio\Alice\ObjectInterface;
use Sylius\Resource\Model\TranslatableInterface;

/**
 * Gives every translatable fixture a fallback locale before it is hydrated.
 *
 * Sylius 2's TranslatableTrait hands the fallback locale straight to the
 * translations collection, so a null fallback is a TypeError rather than a
 * miss. In the application a translatable entity either comes from Sylius'
 * TranslatableFactory, which sets both locales, or is loaded from the database,
 * where ORMTranslatableListener assigns them. Alice does neither -- it calls the
 * constructor and starts hydrating -- so the first `name:` in a fixture blew up.
 *
 * Hydration is the right seam: it is where the failure happens, and it runs
 * before anything else touches the object. Fidry's ProcessorInterface is not an
 * option, because PersisterLoader::load() finishes generating every object,
 * hydration included, before the first preProcess() call.
 *
 * A fixture that sets fallbackLocale itself still wins, since that is hydrated
 * afterwards.
 */
final class TranslatableLocaleHydrator implements HydratorInterface, ValueResolverAwareInterface
{
    public function __construct(
        private readonly HydratorInterface $decorated,
        private readonly string $defaultLocale,
    ) {
    }

    /**
     * SimpleObjectGenerator hands the resolver to its hydrator this way, and a
     * decorator that swallowed it would leave the real hydrator without one.
     */
    public function withValueResolver(ValueResolverInterface $resolver): self
    {
        $decorated = $this->decorated;

        if ($decorated instanceof ValueResolverAwareInterface) {
            $decorated = $decorated->withValueResolver($resolver);
        }

        return new self($decorated, $this->defaultLocale);
    }

    public function hydrate(
        ObjectInterface $object,
        ResolvedFixtureSet $fixtureSet,
        GenerationContext $context,
    ): ResolvedFixtureSet {
        $instance = $object->getInstance();

        if ($instance instanceof TranslatableInterface) {
            $instance->setFallbackLocale($this->defaultLocale);
        }

        return $this->decorated->hydrate($object, $fixtureSet, $context);
    }
}
