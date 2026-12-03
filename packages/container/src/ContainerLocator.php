<?php

declare(strict_types=1);

namespace LombokClarion\Container;

/**
 * A per-request handle to the CURRENT container, set by Kernel::handle()
 * (and restoreable in tests). It exists for exactly ONE consumer class:
 * lazy middleware (finding LK-D03).
 *
 * WHY IT EXISTS. Value-carrying instance middleware (Authorize::role('x'),
 * RateLimit::perMinute(5)) is built at routes.php build time — boot. If such
 * middleware needs a SERVICE (Authorize wants AuthManager), the naive
 * capture of the container at boot breaks under a persistent runtime
 * (Swoole): the captured instance carries the FIRST request's state forever.
 * The safe documented pattern — class-string middleware, resolved per request
 * by Kernel::buildPipeline() — cannot carry scalar values.
 *
 * LazyMiddleware closes that gap: it is built at boot carrying ONLY scalars,
 * and resolves its class (and any class-typed constructor parameters) from
 * ContainerLocator::current() at REQUEST time — when Kernel::handle() has
 * installed the container for THIS request. Per-request state stays
 * per-request; scalars stay explicit.
 *
 * Deliberately narrow: nothing else in the framework may read it. It is a
 * seam for lazy middleware, not a service locator — grabbing arbitrary
 * services from anywhere defeats the explicit-binding philosophy the
 * framework exists for.
 */
final class ContainerLocator
{
    private static ?ContainerInterface $current = null;

    public static function set(?ContainerInterface $container): void
    {
        self::$current = $container;
    }

    public static function current(): ?ContainerInterface
    {
        return self::$current;
    }
}
