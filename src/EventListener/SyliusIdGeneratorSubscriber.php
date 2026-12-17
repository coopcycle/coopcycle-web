<?php

namespace AppBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Id\IdentityGenerator;
use Doctrine\ORM\Mapping\ClassMetadataInfo;
use Sylius\Component\Resource\Model\ResourceInterface;

/**
 * This class is needed because Sylius uses the "AUTO" strategy, which doesn't work in PostgreSQL.
 */
#[AsDoctrineListener(event: Events::loadClassMetadata, connection: 'default')]
class SyliusIdGeneratorSubscriber
{
    public function loadClassMetadata(LoadClassMetadataEventArgs $args)
    {
        $metadata = $args->getClassMetadata();

        if (!$metadata->getReflectionClass()->implementsInterface(ResourceInterface::class)) {
            return;
        }

        // Only rewrite the ids Sylius leaves on AUTO, which Doctrine turns into
        // SEQUENCE on PostgreSQL. Sylius 2 added entities with a custom
        // generator -- PaymentRequest builds its own hash id -- and those have
        // no sequenceGeneratorDefinition to read.
        if ($metadata->isIdGeneratorSequence()) {
            $metadata->setIdGenerator(new IdentityGenerator($metadata->sequenceGeneratorDefinition['sequenceName']));
            $metadata->setIdGeneratorType(ClassMetadataInfo::GENERATOR_TYPE_IDENTITY);
        }
    }
}
