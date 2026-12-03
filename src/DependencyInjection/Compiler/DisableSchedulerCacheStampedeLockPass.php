<?php

namespace AppBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Turns off cache-stampede protection for the scheduler's checkpoint pool.
 *
 * Symfony\Component\Cache\LockRegistry guards ->get() recomputation by
 * flock()ing one of 25 PHP files shipped inside vendor/symfony/cache, picked
 * with crc32($key) % 25. Every instance stores its scheduler state under the
 * same key, "scheduler_checkpoint_default", which maps to index 9
 * (Adapter/FilesystemAdapter.php).
 *
 * Deploys symlink vendor/ to a single shared release directory
 * (deployer/platform.php, task deploy:create_dirs), so that is one inode for
 * every instance on the host. All of the host's scheduler workers therefore
 * queue on a single lock: one computes, the rest wait, time out,
 * force-recompute anyway, and log two INFO lines on the "cache" channel each
 * time round. On worker11 that wrote ~24 GB/day and filled the disk on
 * 2026-12-01.
 *
 * Stampede protection exists to stop a thundering herd of web requests
 * recomputing an expensive value at once. Reading this checkpoint from Redis is
 * cheap, and it is NOT what keeps scheduled tasks from double-firing -- that is
 * the ->lock() in AppBundle\Scheduler\BaseProvider, which is untouched.
 *
 * Scoped to this one pool on purpose: every other cache keeps its protection.
 */
final class DisableSchedulerCacheStampedeLockPass implements CompilerPassInterface
{
    private const POOL = 'scheduler.cache';

    public function process(ContainerBuilder $container): void
    {
        // With the profiler on (dev/test), the pool is decorated by a
        // TraceableAdapter, which does not implement setCallbackWrapper() --
        // calling it there is a fatal error. The real adapter is then the
        // decorated inner service.
        foreach ([self::POOL . '.recorder_inner', self::POOL] as $id) {
            if (!$container->hasDefinition($id)) {
                continue;
            }

            $definition = $container->getDefinition($id);
            $class = $container->getParameterBag()->resolveValue($definition->getClass());

            if (!\is_string($class) || !method_exists($class, 'setCallbackWrapper')) {
                continue;
            }

            // ContractsTrait::setCallbackWrapper(null) replaces the LockRegistry
            // wrapper with a pass-through that just invokes the callback.
            $definition->addMethodCall('setCallbackWrapper', [null]);

            return;
        }
    }
}
