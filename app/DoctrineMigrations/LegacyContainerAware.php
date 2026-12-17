<?php declare(strict_types = 1);

namespace Application\Migrations;

use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Stands in for Symfony's ContainerAwareTrait, which Symfony 7 removed.
 *
 * The migrations using this are from 2018 to 2022 and reach into the service
 * container for factories, repositories and parameters. Nothing has injected
 * that container since doctrine/doctrine-migrations-bundle 3.3 deprecated
 * ContainerAwareMigrationFactory, and that factory is itself unusable on
 * Symfony 7 because it type-hints the interface Symfony deleted. So the
 * property below is always null and those data steps cannot run: every
 * database old enough to need them ran them years ago, and a new install
 * builds its schema from the entities instead of replaying them.
 *
 * This keeps the files parsing, and keeps what they once did on the record,
 * without pretending the container is still available.
 */
trait LegacyContainerAware
{
    protected ?ContainerInterface $container = null;

    public function setContainer(?ContainerInterface $container = null): void
    {
        $this->container = $container;
    }
}
