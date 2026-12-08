<?php

declare(strict_types=1);

namespace LombokClarion\Security;

use PDO;

/**
 * DB-backed rate-limit store (finding LK-B02) — the default where the
 * in-memory store silently does nothing.
 *
 * THE BUG THIS FIXES: the container (dev or compiled) is rebuilt on EVERY
 * request under FPM / php -S / cgi. `InMemoryRateLimitStore` is a singleton
 * of that container, so its counters died with the request: five failed
 * logins never produced a lockout, attempt six sailed through, and nothing
 * errored — the limiter LOOKED wired and was a no-op. It only works when the
 * container itself lives across requests (Swoole, Roadrunner, workerman,
 * frankenphp). ServiceFactories::rateLimitStore() now picks THIS store on
 * per-request SAPIs when the `rate_limit_buckets` table exists (created by
 * `migrate`), and `doctor --deep` warns when the pick falls back to memory.
 *
 * DESIGN:
 *  - One generic table, `rate_limit_buckets` — PRIMARY KEY (bucket_key,
 *    window_started_at). Windows are FIXED and clock-aligned (window start
 *    = now - now % windowSeconds), so two FPM workers agree on the bucket
 *    without coordination; a new window simply starts a new row.
 *  - The increment is one upsert: `INSERT ... ON DUPLICATE KEY UPDATE
 *    hits = hits + 1` (mysql/mariadb), `ON CONFLICT (bucket_key,
 *    window_started_at) DO UPDATE SET hits = rate_limit_buckets.hits + 1`
 *    (sqlite ≥3.24, pgsql). Both run atomically inside the statement —
 *    no read-modify-write race between workers.
 *  - A read follows, scoped to the CURRENT window, so a hit that raced a
 *    window boundary reads the new window's count, never the old one.
 *  - Stale windows are garbage-collected opportunistically (1-in-25
 *    increments deletes rows older than 24h) — no cron needed, no unbounded
 *    growth on hot keys.
 *
 * The key namespaces itself: the RateLimit middleware composes
 * ip|method|path; an application adding login lockout composes its own
 * ("lockout|" . email) — same store, same guarantees.
 */
final class DatabaseRateLimitStore implements RateLimitStore
{
    public const TABLE = 'rate_limit_buckets';

    /** Rows older than this are garbage; windows are minutes, not days. */
    private const GC_HORIZON = 86400;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function increment(string $key, int $windowSeconds): int
    {
        $now = time();
        $windowStart = $now - ($now % max(1, $windowSeconds));

        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $sql = 'INSERT INTO rate_limit_buckets (bucket_key, window_started_at, hits) '
                . 'VALUES (?, ?, 1) '
                . 'ON DUPLICATE KEY UPDATE hits = hits + 1';
        } else {
            $sql = 'INSERT INTO rate_limit_buckets (bucket_key, window_started_at, hits) '
                . 'VALUES (?, ?, 1) '
                . 'ON CONFLICT (bucket_key, window_started_at) DO UPDATE SET hits = rate_limit_buckets.hits + 1';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$key, $windowStart]);

        // Scoped to THIS window: a row from the previous window must never
        // leak its count into the new one.
        $read = $this->pdo->prepare(
            'SELECT hits FROM rate_limit_buckets WHERE bucket_key = ? AND window_started_at = ?'
        );
        $read->execute([$key, $windowStart]);
        $hits = $read->fetchColumn();
        $count = $hits === false ? 1 : (int) $hits;

        $this->collectGarbage($now);

        return $count;
    }

    /**
     * Cheap, bounded maintenance piggybacked on increments — not a cron
     * dependency, not an every-request cost.
     */
    private function collectGarbage(int $now): void
    {
        if (random_int(1, 25) !== 1) {
            return;
        }

        try {
            $this->pdo->prepare('DELETE FROM rate_limit_buckets WHERE window_started_at < ?')
                ->execute([$now - self::GC_HORIZON]);
        } catch (\Throwable) {
            // GC is best-effort housekeeping; a locked table on another
            // driver must never fail the request that just incremented.
        }
    }
}
