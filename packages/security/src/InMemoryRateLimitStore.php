<?php

declare(strict_types=1);

namespace LombokClarion\Security;

/**
 * IN-MEMORY ONLY — and "memory" means THIS container instance's memory.
 *
 * Finding LK-B02, verified in the project ERP port: under FPM / php -S / cgi
 * the container is rebuilt on EVERY request, so this store's counters are
 * reset per request — five failed logins never lock anything out, attempt
 * six sails through, and NOTHING errors. The limiter looks wired and is a
 * no-op. This store is only valid when the container itself lives across
 * requests (Swoole, Roadrunner, workerman, frankenphp).
 *
 * Defaults:
 *  - ServiceFactories::rateLimitStore() picks {@see DatabaseRateLimitStore}
 *    automatically on per-request SAPIs (the `rate_limit_buckets` table is
 *    created by `migrate`).
 *  - `doctor --deep` warns when the binding is memory-backed without a
 *    long-running container to justify it.
 *
 * For horizontal scale across MANY machines, bind a Redis/Memcached
 * implementation — this store and the DB store are both per-database only.
 */
final class InMemoryRateLimitStore implements RateLimitStore
{
    /** @var array<string, array{count: int, windowStart: int}> */
    private array $counters = [];

    public function increment(string $key, int $windowSeconds): int
    {
        $now = time();
        $entry = $this->counters[$key] ?? ['count' => 0, 'windowStart' => $now];

        if ($now - $entry['windowStart'] >= $windowSeconds) {
            $entry = ['count' => 0, 'windowStart' => $now];
        }

        $entry['count']++;
        $this->counters[$key] = $entry;

        return $entry['count'];
    }
}
