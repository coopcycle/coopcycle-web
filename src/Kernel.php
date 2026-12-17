<?php

namespace AppBundle;

use AppBundle\DependencyInjection\Compiler\DisableSchedulerCacheStampedeLockPass;
use AppBundle\Transporter\TransporterImporterInterface;
use AppBundle\Transporter\TransporterTransformerInterface;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    protected function build(ContainerBuilder $container): void
    {
        // Here rather than with #[AutoconfigureTag] on the interfaces: Symfony only reads
        // it from an interface found while scanning a `resource:` directory, which
        // src/Transporter isn't, and the private integrations' services must get it too.
        $container->registerForAutoconfiguration(TransporterImporterInterface::class)
            ->addTag(TransporterImporterInterface::TAG);
        $container->registerForAutoconfiguration(TransporterTransformerInterface::class)
            ->addTag(TransporterTransformerInterface::TAG);

        // BEFORE_REMOVING: CachePoolPass must have resolved the pool's class, and
        // the profiler's TraceableAdapter decoration must already have created
        // the inner service, before the pass can pick the right target.
        $container->addCompilerPass(
            new DisableSchedulerCacheStampedeLockPass(),
            PassConfig::TYPE_BEFORE_REMOVING
        );
    }

    /**
     * {@inheritdoc}
     */
    public function getProjectDir(): string
    {
        // Absolute, always: a relative value here makes the config globs in
        // MicroKernelTrait match nothing on Symfony 7, so the container is
        // built from bundle defaults and the first bundle to require an
        // option reports it missing -- pointing at config that is in fact
        // present and correct. See the note in bin/console.
        if (isset($_ENV['APP_PROJECT_DIR'])) {
            return $this->toAbsoluteDir($_ENV['APP_PROJECT_DIR']);
        } elseif (isset($_SERVER['APP_PROJECT_DIR'])) {
            return $this->toAbsoluteDir($_SERVER['APP_PROJECT_DIR']);
        }

        return parent::getProjectDir();
    }

    private function toAbsoluteDir(string $dir): string
    {
        if (str_starts_with($dir, '/')) {
            return $dir;
        }

        return realpath($dir) ?: $dir;
    }

    /**
     * {@inheritdoc}
     */
    public function getLogDir(): string
    {
        // Just to add the "s"
        return $_SERVER['APP_LOG_DIR'] ?? ($this->getProjectDir().'/var/logs');
    }
}
