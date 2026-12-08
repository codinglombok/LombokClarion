# ADR-0003 — DB-backed rate limiting is the default outside long-running runtimes

- Status: Accepted (v2.2.0 — LK-B02)
- Provenance: consumer finding LK-B02, "highest priority in the round-2 list"; verified end-to-end (6th hit across two PDO handles → 429)

## Context

`RateLimit::perMinute(5)` with an in-memory store looked correct and was a
silent no-op on every per-request runtime (php -S, FPM, cgi): the container
is rebuilt per request, so the store's counters died with it. The failure
mode is the worst kind — a security control that reads as present and does
nothing, with no error anywhere.

## Decision

1. `lombokclarion/security` ships `DatabaseRateLimitStore`: one generic
   table (`rate_limit_buckets`, composite PK `bucket_key` +
   clock-aligned `window_started_at`), atomic upsert per driver, current-
   window reads, opportunistic GC. The bucket key self-namespaces
   (`ip|method|path` composed by the middleware; an app adds its own
   prefixes like `lockout|<email>`).
2. `ServiceFactories::rateLimitStore()` AUTO-PICKS: memory only on
   long-running container runtimes (Swoole/RoadRunner/workerman/frankenphp);
   DB-backed otherwise when the table exists (created by the demo
   migration); memory fallback without the table — with `doctor --deep`
   naming the fix instead of a request 500-ing.
3. `doctor --deep` WARNS (not infos) when the binding resolves to memory
   without a long-running runtime to justify it; the
   `InMemoryRateLimitStore` docblock states the per-request reality in full.
4. The store interface stays pluggable (E-05): Redis remains the documented
   production binding, deliberately unbuilt until a deployment needs it.

## Consequences

- Rate limiting works out of the box on the runtimes most PHP actually
  ships on.
- One extra table per application (created by `migrate`) — acceptable
  overhead for a control that must survive request boundaries.
- A long-running runtime MAY choose memory explicitly for speed; that is
  now an informed choice, not a default trap.
