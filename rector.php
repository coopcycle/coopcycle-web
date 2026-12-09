<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Class_\CompleteDynamicPropertiesRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\If_\ReduceAlwaysFalseIfOrRector;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withPreparedSets(deadCode: true)
    ->withSets([
        SetList::DEAD_CODE,
        SetList::PHP_83,
    ])
    // Rector 2 dropped the versioned SymfonySetList::SYMFONY_* constants. The
    // composer-based set reads the Symfony version from composer.lock and
    // applies the matching rules, so this follows us from 6.4 to 7.4 on its own.
    ->withComposerBased(symfony: true, doctrine: true, twig: true)
    ->withAttributesSets(symfony: true)
    ->withSkip([
        __DIR__ . '/app/DoctrineMigrations',
        ReduceAlwaysFalseIfOrRector::class,
    ])
    ->withParallel(timeoutSeconds: 600)
    ->withSymfonyContainerXml(__DIR__ . '/var/cache/dev/AppBundle_KernelDevDebugContainer.xml')
    ->withRules([
        CompleteDynamicPropertiesRector::class,
    ])
;
