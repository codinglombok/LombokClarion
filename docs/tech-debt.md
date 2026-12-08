# Tech debt & honest ledger — LombokClarion

> Policy: this repo says what it does NOT do. Every entry here is real,
> verifiable, and either (a) deliberate with the reason, (b) tracked with a
> trigger, or (c) environment-gated. Nothing on this page is a silent gap.
> Format follows the "honesty principles" the monorepo was built with: a
> limitation written down is a limitation handled; one hidden is a bug.

Status legend: **OPEN** (tracked, has a trigger) · **FIXED** (closed, with
the release that closed it) · **BY DESIGN** (deliberate, documented — do not
"fix" without an ADR).

## Ledger

### TD-CL-1 — `composer.lock` content-hash drifts behind `composer.json` (OPEN)

- The root `composer.json` gained `require-dev` entries
  (`lombokclarion/phpstan-rules`, and the opt-in packages) that the lock
  snapshot predates; `composer validate --strict` reports the drift plus the
  lockstep `"*"` constraints (which are BY DESIGN — the tag is the version,
  see [`PUBLISHING.md`](PUBLISHING.md)).
- Impact: none for the framework's own CI — `.github/workflows/ci.yml`
  deliberately JSON-validates the manifests and never `composer update`s;
  consumers install via Packagist (per-package), not from this lock.
- Trigger: regenerate the lock in a network-capable environment
  (`composer update --lock`) and commit it together with the next release
  that touches `require*`; never hand-edit the lock.

### TD-30 — QueryBuilder does not cover aggregate/window/subquery projections (OPEN, narrowed)

- LK-D11 (v2.4.0) delivered alias FROM, `selectAs()` and aliased joins.
  What remains outside the builder API on purpose: scalar subqueries in
  projections (`(SELECT COUNT(*) …) AS item_count`), correlated aggregates
  (`SUM/CASE` + subquery), `NOT IN (SELECT …)`, and multi-column `ORDER BY`.
  These stay raw-PDO-prepared in consumer repositories (placeholder-only,
  still amenable to `audit:sql` review).
- Trigger: multi-column `ORDER BY` is the smallest unlock — accepted as
  roadmap item R1 ([`roadmap.md`](roadmap.md)); the rest is BY DESIGN for the
  builder's "reads like SQL, injects nothing" scope.

### TD-RL-1 — blanket (whole-API) rate limiting is an application middleware (OPEN)

- `RateLimit` keys buckets per `(peer | METHOD | path)` — correct for
  endpoint limiters (login, imports). A whole-API limiter ("60 req/min per
  user across everything") is a different shape; consumers build it as an
  app middleware today (proven in the project ERP's hardening phase).
- Trigger: accepted as roadmap item R2 (`scope: 'global'`); no consumer
  needs it enough to justify breaking the bucket-key contract.

### TD-WIN-1 — CI audit steps could drift from the audits' own rules (FIXED v2.6.1)

- `SchemaBuilder::dropTable()` assembled `DROP TABLE IF EXISTS` by string
  concatenation — safe in reality (identifier-validated + quoted) but
  outside the file's own `TrustedDdl::mark()` convention, so the framework's
  own CI gate (`audit:sql packages`) flagged it. Closed in v2.6.1 by routing
  the statement through `sprintf` + `TrustedDdl::mark()` (behavior-identical;
  `DROP` is in the verb list).
- Same release: the windows CI job now runs `key:generate` before the
  `doctor` smoke — a fresh clone has no `.env`, and `doctor` (correctly)
  fails without one; the step now mirrors the documented first-boot flow.

### TD-CI-1 — DB coverage in CI is sqlite-only (OPEN)

- The suite runs everywhere on SQLite; mysql/pgsql paths are covered by
  driver-aware tests that skip when the driver is absent, plus grammar
  render-variants (`MySqlGrammar`) that run without a server. A live
  matrix is accepted (roadmap R5) — until then, "MySQL supported" is a
  documented capability, not a CI-verified fact.

### TD-I18N-1 — docs translation freshness is process-guarded, not CI-guarded (OPEN)

- `docs/i18n/` carries the Indonesian-first translations with tracked
  version banners; the policy (banners updated in the same change that
  refreshes them) is manual. A CI freshness check is the accepted follow-up
  (roadmap R6).

### TD-QR-1 — LombokQRCode is vendored as an empty directory (BY DESIGN)

- `resources/lombokqrcode/` holds only `.gitkeep`. There is no integration
  surface, so there is deliberately no feedback document and no vendored
  dist — writing findings without a verifiable surface would be invention.

### TD-PARITY-1 — compiled-boot parity is enforced, not trusted (BY DESIGN since v2.2.0)

- The compiler cannot see inside closures; a factory that resolves
  undeclared services stays invisible to `optimize`. The answer is the
  parity probe (LK-D10): `optimize` resolves every candidate id from BOTH
  containers and reports `[parity]` mismatches instead of trusting the
  compile. What remains true: a binding reachable ONLY through
  runtime-resolved scalars still needs an explicit entry — that is the
  explicit-over-magic trade-off, not debt.

### TD-SB-1 — LombokStorybook is referenced but never vendored (BY DESIGN)

- The badge exists; the package is not vendored in this monorepo and has no
  integration surface here. No findings are claimed about it.

## Known, deliberate limitations (living in the README, kept there on purpose)

The [`README.md`](../README.md) section "Known, deliberate limitations
(documented, not bugs)" is the canonical list for behavior limits
(domain-root installs only, no read-replica env wiring, compiler opacity to
closures, runtime-constructed singletons, heuristic audits, compile-time
config). They are documented where users read them; this ledger does not
duplicate them.

## Verification debts that are NOT accepted

- Suite counts in changelog entries must match CI output — asserted in
  review since the release train (release guardrail, see
  [`RELEASE-PLAYBOOK.md`](RELEASE-PLAYBOOK.md) §"guardrails").
- A feedback round claiming "suite green" without the suite having run on a
  clean checkout is a process violation — the round-2 provenance note ("always
  verify a bundle by cloning it") exists because this actually happened once.
