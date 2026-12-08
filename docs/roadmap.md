# Roadmap — LombokClarion

> Status: 2026-12-08, after the v2.6.0 release train (v2.2.0 … v2.6.0, see
> [`FRAMEWORK-CHANGELOG.md`](FRAMEWORK-CHANGELOG.md)). This document is the
> forward-looking plan. It is fed almost entirely by **E-items** — feature
> proposals from the consumer project ERP's feedback
> ([`FEEDBACK-LOMBOKCLARION.md`](FEEDBACK-LOMBOKCLARION.md)) — plus the
> framework-side residues tracked in [`tech-debt.md`](tech-debt.md).
>
> Discipline: nothing on this page is implemented until a general finding
> (applies to every consumer, not just one app) is triaged into a release
> section with locking tests, exactly like the LK-B/D rounds were.

## How items move

```
consumer feedback (E-item)  →  triage: general vs app-specific
  general    →  implement in a release section + locking tests + changelog
  app-adjacent (useful as a package after a 2nd independent implementation)
             →  candidate `lombokclarion/<pkg>`, tracked below
  app-specific → stays in the consumer app; only the API seam is framework work
```

Pre-releases are cut as `v2.7.0-beta.1` (Packagist flags `beta`; consumers
opt in with `@beta`), per the versioning policy in
[`PUBLISHING.md`](PUBLISHING.md) and the release SOP in
[`RELEASE-PLAYBOOK.md`](RELEASE-PLAYBOOK.md).

## v2.7.0 candidates — accepted, not yet implemented

These are accepted (design direction agreed) with a concrete seam in mind.
Order reflects the smallest-but-most-useful first.

### R1 — QueryBuilder: multi-column `orderBy()`

- **Provenance:** consumer TD-30 residue (aggregate/projection methods that
  stay PDO-prepared even after LK-D11). The framework-side answer identified
  "ORDER BY two columns" as the *smallest request that unlocks real methods*:
  migrating it would move at least 2 repository methods back onto the
  builder API (and `toSql()`/`audit:sql` coverage with them).
- **Acceptance criteria:**
  - `orderBy(['a' => 'ASC', 'b' => 'DESC'])` (ordered map) renders a stable
    multi-term ORDER BY, every term identifier-validated and quoted.
  - Single-column `orderBy('a')` and `orderBy('a', 'DESC')` keep working
    byte-identically (non-breaking).
  - Invalid direction / empty map → `QueryException`, locked by tests
    (SQLite end-to-end + a `MySqlGrammar` render variant).
  - Aggregate projection (subquery-in-projection, correlated aggregates)
    stays documented as PDO-prepared territory — explicitly NOT this item.

### R2 — `RateLimit` global-scope bucket

- **Provenance:** the consumer's project ERP Fase 8 built its
  "60 req/min/user" whole-API limiter as an application middleware
  (`ApiRateLimit`, one bucket per peer for the whole `/api/v1`), because the
  framework's `RateLimit` keys per `(peer | METHOD | path)` — the right
  shape for endpoint limiters (login, imports), not blanket limiters.
- **Acceptance criteria:**
  - `RateLimit::perMinute(n, $store, scope: 'global')` (optional param,
    default = today's per-endpoint behavior) composes the bucket key without
    the method/path parts.
  - Both drivers (`InMemoryRateLimitStore`, `DatabaseRateLimitStore`)
    behave identically under the new scope; locked by tests including the
    two-PDO-handles "two requests" pattern.
  - `audit:security` and `docs/CLI-REFERENCE.md` cover the new form.

### R3 — `serve --watch`

- **Provenance:** E-06 (accepted for v2.3 in the round-2 response; deferred
  twice for one reason: a file-watch design that behaves identically on
  Windows).
- **Acceptance criteria:**
  - `serve --watch` re-runs the `optimize` artifact build (container,
    config, routes, asset manifest) when watched inputs change; the watch
    set is exactly the compiled twins' sources (`config/`, `routes`,
    `bootstrap/*.php`, `resources/`).
  - Works on Windows (polling-based, no inotify dependency) and Unix
    (same polling semantics — explicit over clever).
  - Dev-only guard: refuses to start outside `APP_ENV=local`.

### R4 — `make:usecase`

- **Provenance:** E-07 (accepted for v2.3). Every consumer phase
  scaffolds the same trio by hand: Command (readonly, one class per file) +
  Handler (`implements CommandHandler`) + bus registration.
- **Acceptance criteria:**
  - `make:usecase CreateSupplier --dir=src/Master/Application
    --namespace=App\Master\Application` generates Command + Handler stubs
    (PSR-4 one-class-per-file enforced) and prints the one-line bus
    registration to add — the generator never edits existing files.
  - Follows the `--dir=` + `--namespace=` discipline of LK-D02
    (`make:migration` / `make:seeder`).

### R5 — CI DB matrix (sqlite + mysql +pgsql)

- **Provenance:** release-management open follow-up (D7.2): "makes 'MySQL
  supported' factual in the release notes."
- **Acceptance criteria:**
  - The CI matrix runs the suite on sqlite everywhere plus at least one
    mysql and one pgsql job; driver-skipped tests report as skips, not
    silent green.
  - `deploy/db-roles.sql` gains the MySQL variant (D7.1).

## v3.0-adjacent candidates — need a second independent implementation first

These become **packages** (`lombokclarion/*`) only after a second consumer
proves the shape — the framework does not ship an abstraction from a single
use case.

| Item | Provenance | Package candidate | What must exist first |
|---|---|---|---|
| E-01 `appendOnlyTable()` + QueryBuilder guard | append-only hardening (audit log); the REVOKE half already moved in-migration via LK-B04 | `lombokclarion/audit` (together with E-03) | the guard semantics validated against a second append-only design |
| E-02 `DocumentNumberService` | per-month per-type document sequences, no reuse; the project ERP contract has grown to 4 formats across payroll/kas/pengadaan | `lombokclarion/audit` or `lombokclarion/document` | a second independent implementation with a different format vocabulary |
| E-03 `HashChain` utility | append + verify + report; the consumer's `AuditWriter` + `audit:verify` is the reference implementation | `lombokclarion/audit` | same package trigger as E-01 |
| E-04 Session ↔ Authenticate integration | `packages/session` exists; `Authenticate` is token-HMAC stateless by default | core (`packages/auth`) | the consumer's session policy (rotation on login, TTL, revoke-on-disable) validated in production |
| E-05 rate limiter: Redis driver | LK-B02 delivered the pluggable seam (interface + memory + DB); Redis is the documented production binding | `lombokclarion/security` | a production deployment that actually needs it |

### R6 — CLI message i18n catalogue (D14 program)

- **Provenance:** the round-2 response tracks CLI-message i18n with the
  pre-release policy (`v2.3.0-beta` line). E-08 (id-ID/Nusantara date & money
  catalogs) rides the same program; the `validation` package's 24-locale
  pattern is the template.
- **Acceptance criteria:**
  - CLI messages resolve through a catalogue; `lang` files follow the
    existing `resources/lang/*.php` shape; a translation-freshness guard
    (CI check) covers `docs/i18n/` and the CLI catalogues together.

## Not planned (declined or app-specific, with the reason)

- **Nothing.** Every E-item so far was either implemented (E-05 via
  LK-B02), accepted above, or parked with a concrete trigger. When a
  feedback item turns out app-specific, the framework still does its part:
  it ships the *API seam* (see how LK-B04 → `execTrustedDdl()` un-blocked
  REVOKE-in-migration without the framework growing a policy module).

## Related documents

- [`FEEDBACK-LOMBOKCLARION.md`](FEEDBACK-LOMBOKCLARION.md) — the living
  feedback record (LK-B/D/E IDs, per-phase verification)
- [`tech-debt.md`](tech-debt.md) — honest ledger of residues and
  environment-gated gaps
- [`FRAMEWORK-CHANGELOG.md`](FRAMEWORK-CHANGELOG.md) — what actually shipped
- [`RELEASE-PLAYBOOK.md`](RELEASE-PLAYBOOK.md) · [`PUBLISHING.md`](PUBLISHING.md)
  — how a candidate becomes a tagged release
