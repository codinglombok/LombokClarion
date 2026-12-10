# Changelog

<!--
Release-train map — the rename below is the tag-cut step of
docs/RELEASE-PLAYBOOK.md: "Unreleased" sections became the shipped tag
sections when the release train v2.2.0 … v2.6.0 was cut (2026-12-08).

| Tag | Local build | Date | Suite (tests/assertions) | Contents |
|---|---|---|---|---|
| v2.6.1 | — | 2026-12-08 | 684 / 2159 | CI-gate compliance: dropTable → TrustedDdl::mark, windows job key:generate |
| v2.6.0 | LombokClarion-fixed-r4.6-2026-12-07 | 2026-12-07 | 684 / 2159 | Round 8 — LK-D14 |
| v2.5.1 | LombokClarion-fixed-r4.5-2026-12-07 | 2026-12-07 | 677 / 2129 | Round 7 — LK-D13 (docs-only) |
| v2.5.0 | LombokClarion-fixed-r4.4-2026-12-07 | 2026-12-07 | 677 / 2129 | Round 6 — LK-D12 |
| v2.4.0 | LombokClarion-fixed-r4.3-2026-12-07 | 2026-12-07 | 671 / 2107 | Round 5 — LK-D11 |
| v2.3.0 | LombokClarion-fixed-r4.2-sync-2026-12-06 | 2026-12-06 | 663 / 2076 | vendor sync (LombokCSS 0.1.14, LombokCharts 0.1.10, TableSheet PHP 1.0.2) |
| v2.2.1 | LombokClarion-fixed-r4.1-2026-12-06 | 2026-12-06 | 649 / 2012 | adoption verification — doctor mirrors boot .env load |
| v2.2.0 | lkfixes-r4 (2026-12-04) | 2026-12-04 | 562 / 1824 | rounds 1–4: DX audit D1–D18 + LK-B01…B05 + LK-D01…D10 |
| (pre-train) | dxfixes / lkfixes / lkfixes-r3 | 2026-12-02 → 04 | 515 / 550 / 555 | absorbed into v2.2.0 |
| v1.0.0 · v2.0.0 · v2.1.0 | canonical repo main @ 3aa9405 | ≤ 2026-11-28 | see sections below | historical line |
-->


## v2.6.1 — CI-gate compliance: dropTable through TrustedDdl::mark, windows doctor gets its .env (2026-12-08)

Bugfix-only patch (no API change, no behavior change) that closes the two
gaps the release-train CI verification surfaced when the train was finally
run against a clean checkout:

- **`SchemaBuilder::dropTable()` now assembles its statement through the
  same two seams as `createTable()`/`addColumn()`** — identifier validated
  (`Identifier::validate`), SQL built with `sprintf`, passed through
  `TrustedDdl::mark()` (`DROP` is in the verb list, the SQL is handed back
  unchanged). The previous bare-concatenation form was behavior-identical
  and equally injection-safe, but it violated the file's own audit
  convention — so the framework's own CI gate
  (`audit:sql packages --explain --exclude=packages/persistence/src/QueryBuilder.php`)
  reported `SchemaBuilder.php: "SQL query/prepare built via string
  concatenation with variable"` and stayed red on every build since round 1
  (verified across r4.1…r4.6 trees: the same 1 finding in all of them; the
  offline verifications had run `audit:sql` on `app` only). Locked by the
  gate itself plus the existing `dropTable` tests (SQL byte-identical).
- **The windows CI job runs `key:generate` before the `doctor` smoke.** A
  fresh checkout has NO `.env` — and `doctor` (correctly, per finding #44)
  treats unset `APP_ENV` as production and fails on a missing/weak
  `APP_KEY`. The step therefore could never pass on a bare runner; it now
  mirrors the documented first-boot flow (README: `key:generate` REQUIRED
  before serving) and `doctor`'s exit 0 regains its meaning — "a coherent
  local environment", not "an environment that can never exist".
- Suite: 684 tests / 2159 assertions, green (no test changes); both
  `audit:sql` scopes now report no issues.

## v2.6.0 — Round 8: LK-D14 controller invocation contract + Request member access (2026-12-07)


- **`Kernel::dispatch` enforces the invocation contract with the fix spelled
  out.** Controllers are always invoked with exactly one argument — the
  Request; route placeholders arrive via `$request->attribute('<name>')`. A
  controller written against other frameworks' convention
  (`store(Request $request, string $template)`) used to die at HTTP as a raw
  PHP `ArgumentCountError` ("Too few arguments … 1 passed … exactly 2
  expected") naming neither the contract nor the remedy — and the ERP's unit
  tests stayed green because they call the handler directly, so only
  production-style HTTP surfaced it. `dispatch()` now reflects the controller
  method once per dispatch (cheap; the failure path was a 500 anyway) and
  throws `RuntimeException` naming the method, the required-beyond-Request
  parameters, the exact per-param call (`$template →
  $request->attribute('template')`), the matched route (`POST
  /api/v1/imports/{template}` — placeholders ARE the attribute keys), and the
  HOW-TO section. Variadic and defaulted parameters are satisfied by the
  single-argument call and never flagged; a non-Request first parameter
  (`store(string $template)`) is flagged too; a missing method keeps the
  native "undefined method" Error verbatim. Locked by
  `tests/LkFeedbackD14Test.php`.
- **`Request::__get` disarms the property-access footgun in two parts.** The
  Request API is methods (`header()`, `ip()`, `input()`, `attribute()`);
  members are `readonly` (`$attributes` is private). ERP Fase 7 hit
  `$request->ip` — a PHP "Undefined property" WARNING that, with
  display_errors=On, prints INTO the response body before the JSON (verified
  by execution: the warning text lands mid-stream, shipping a corrupt "200"
  that fails visibly rather than loudly). Now: `ip` works as a compat shim
  returning exactly what `ip()` returns (no deprecation is emitted because
  this class of environment prints deprecations into the body too; the
  canonical form stays the method), and any OTHER unknown property throws a
  `LogicException` naming the real methods (`$attributes → attribute('key')`,
  `$post → input('key')`) — rendered as a 500 by the ErrorHandler, never a
  contaminated 200. Public readonly members stay directly accessible.
- **`docs/HOW-TO.md` gains "§3c Controller & route params"** — the
  `($request)`-only contract, `attribute()` as the way to read route params,
  the placeholder table (`{id}`/`{id:string}` = one segment any string;
  `{id:int}` = digits, narrows to 404 and CASTS to int; the vocabulary is
  deliberately tiny — uuid/slug/dates are input validation, not URL
  patterns), the verbatim guard message, the `ip()` method contract
  (deliberately NOT proxy-aware — `X-Forwarded-For` is client-forged, worse
  than null for audit columns), the shim/exception behavior, and the
  display_errors note (production keeps it Off; the framework never touches
  runtime ini).
- Suite: 684 tests / 2159 assertions green (677+7 new, LkFeedbackD14Test).

## v2.5.1 — Round 7: LK-D13 template grammar, docs-only (2026-12-07)


- **`docs/HOW-TO.md` gains "§3b Template syntax — grammar view"** — the first
  real documentation of the template grammar, which until now lived only in
  the `ViewCompiler` docblock. ERP Fase 6 hit exactly the two traps the
  missing docs allowed: a `@php … @endphp` block written Blade-style (the
  compiler has no `@php` — unknown `@` tokens pass through as LITERAL TEXT,
  so the code never executed and appeared verbatim in the page), and a `~`
  concat inside `{{ }}` (Blade habit; `~` is not a PHP operator here — hard
  `ParseError`). The new section documents, every claim verified by
  execution on this build: the two echo forms (`{{ }}` ALWAYS escapes with
  `htmlspecialchars(..., ENT_QUOTES, 'UTF-8', null → ''; `{!! !!}` is raw and
  flagged by `audit:sql` unless the expression contains `Safe::mark(` — scan
  runs BY DEFAULT, the `--xss` flag is compatibility); the complete directive
  list with the parenthesised-argument requirement and the exact
  `ViewException: Unbalanced parentheses` failure; `.` as THE concat
  operator; the no-`@php` rationale (any `@word` can be legitimate text —
  email, CSS `@media` — so the compiler cannot guess; pass-through is the
  loud failure mode); the "heavy data in controller, thin template" pattern
  with the repo's own `resources/views/dashboard.lc.php` chart-JSON example;
  and two raw-output rules that surprised even a careful app team — raw
  echoes MUST use the fully-qualified `\LombokClarion\View\Safe::mark()`
  (compiled views have no namespace; a bare `Safe::` fails with
  `Error: Class "Safe" not found`), and `Safe::mark()` is a REVIEW MARKER,
  not a filter (it sanitizes nothing — the marked value must already be safe).
- **Deliberately NOT changed:** the compiler still does not error on unknown
  `@` directives. LK-D13 is a docs finding; adding unknown-directive
  detection would false-positive on legitimate `@word` text (email addresses,
  CSS `@media` inside templates) and is a feature decision, not a doc fix.
- No framework code changed; suite unchanged at 677 tests / 2129 assertions.

## v2.5.0 — Round 6: LK-D12 sanctioned data migrations (2026-12-07)


- **`SchemaBuilder::statement(string $sql, array $bindings = []): int` — the
  DML sibling of `execTrustedDdl()`.** ERP Fase 5's TD-27 need (re-add
  `period_id NOT NULL + FK`) has no `ALTER COLUMN SET NOT NULL` on SQLite —
  the idiomatic path is a table rebuild (`CREATE new` → backfill
  `INSERT INTO new SELECT …` → `DROP old` → `RENAME`), and the backfill line
  is exactly what `execTrustedDdl()` must reject (it carries values, so it
  cannot pass a DDL-only hatch) while `SchemaBuilder` hid its PDO entirely.
  The fix gives data migrations a sanctioned door with the same rules as the
  DDL door: every dynamic value is a bound placeholder, nothing user-supplied
  enters the statement, migration code is trusted — and because binding IS
  the safe path, the call site passes `audit:sql` / NoRawSqlValuesRule without
  any marker. Returns the affected row count so a backfill can assert its own
  progress. Static literals in migration SQL (`WHERE direction = 'IN'`) stay
  fine — reviewed code, not runtime data.
- **`MigrateCommand` and `SeedCommand` carry the LK-B03 factories map.** The
  runner-level `factories` parameter existed since round 2, but BOTH commands
  hardwired `new $class()` — the feature was unreachable from the CLI, so a
  migration with a constructor dependency (a PDO for a backfill, a hasher, a
  clock) simply could not run outside tests. Both commands now take an
  optional `factories` map (array-callable, wired in bootstrap/console.php
  next to the manifest) and pass it through per connection; the manifest
  itself stays a plain ordered class-string list (its job is ORDER, not
  wiring — an assoc manifest shape would be implicit-convention territory).
  Non-breaking: without factories, `new $class()` remains the default.
- **`TrustedDdl::mark()` rejection message now points at the new door** —
  "For a DATA migration from migration code (INSERT/UPDATE/DELETE backfill),
  use SchemaBuilder::statement($sql, $bindings) — placeholders required, no
  marker needed." ERP quoted the old message verbatim as the dead end that
  started the finding; the message now ends the dead end.
- **Locking tests (`tests/LkFeedbackD12Test.php`, 6 tests):** statement()
  INSERT/UPDATE/DELETE with mixed-name bindings incl. quotes inside values;
  execTrustedDdl() still rejects DML with the new pointer AND the row count
  proves nothing was laundered through it; the full SQLite rebuild migration
  (CREATE → backfill → DROP → RENAME, transactional, idempotent re-run,
  post-rebuild NOT NULL enforced) runs through MigrationRunner; MigrateCommand
  runs a PDO-dependent migration from the CLI via factories (effect verified
  on the connection, second run reports "Nothing to migrate"); MigrateCommand
  without factories still runs no-arg migrations; SeedCommand factories parity.

## v2.4.0 — Round 5: LK-D11 QueryBuilder alias FROM / selectAs / aliased joins (2026-12-07)


- **`QueryBuilder` gains join-projection aliases: `FROM … AS` and `col AS result`.**
  ERP's Fase 3 read projections (`worker_attendance wa JOIN workers w …` with
  display labels) hit two walls: the identifier validator rejected
  `'worker_attendance wa'` as a TABLE name — correct in itself, but there was
  no entry point for a FROM alias — and `select('wa.id AS id')` quoted the
  whole string as ONE identifier (`"wa"."id AS id"`), while unaliased join
  columns collapsed in `PDO::FETCH_ASSOC` (every table's `id` kept only the
  last). The fix gives both concepts explicit slots instead of loosening the
  validator: `new QueryBuilder($pdo, 'worker_attendance', alias: 'wa')` (the
  alias is validated like any identifier and only affects the SELECT FROM —
  insert/update/delete keep the bare table name), `selectAs(['wa.id' => 'id',
  'w.full_name' => 'worker_name'])` (keys go through the same qualifyColumn()
  path; values must be plain identifiers, validated + quoted), and
  `join()/leftJoin(..., alias: 'w')` renders `JOIN "workers" AS "w"`. The
  free-space attempts that were wrong before are STILL wrong now —
  `'worker_attendance wa'` as a table, `'wa wa'`/'"w"'/'bad alias' as an alias,
  and `selectAs([])` all throw `QueryException`. ERP's exact Fase-3 projection
  (4 tables, 3 aliased joins, LEFT JOIN school, distinct result keys) is pinned
  end-to-end on real SQLite in `tests/LkFeedbackD11Test.php` — 8 tests, incl.
  the MySQL-grammar variant and the update-with-alias-stays-bare-table case.
  Drop-in verified: with only `QueryBuilder.php` copied into the ERP's vendored
  `packages/`, the ERP v0.4.0 suite stays 104 tests / 371 assertions green, so
  TD-30 (three repository methods on raw PDO prepared) can move back onto the
  builder. Framework suite: 663 → 671 tests / 2076 → 2107 assertions, 0
  failures; gates on a fresh smoke copy: `doctor` all checks passed, parity
  probe 32 ids / 0 mismatches, `audit:sql` and `audit:security` no issues.

## v2.2.1 — Adoption verification: doctor mirrors the boot .env load (2026-12-06)


- **`doctor` now mirrors the boot's `.env` load for the root it diagnoses.**
  `DoctorCommand` judged APP_ENV / APP_KEY / DB_* from the PROCESS environment
  only — but the #44 guard it claims to mirror always runs AFTER
  `autoload.php` has loaded the project `.env` (bootstrap/env.php) into that
  environment. Point doctor at a root other than the boot cwd (a CI job, a
  deploy-box check, or the tests' temp app roots) and it silently ignored
  that root's `.env`, reporting verdicts the real boot would never reach:
  three `DoctorDeepTest` cases that write a valid APP_KEY into their temp
  root's `.env` then expect `doctor --deep` to pass FAILED on any clean
  checkout (`[FAIL] APP_KEY missing … while APP_ENV=testing`) — they could
  only pass on a machine whose runner happened to carry a real APP_KEY in
  the process environment. Fix: `run()` loads `rootDir/.env` through
  `bootstrap/env.php` — the diagnosed root's own copy first, then the
  monorepo's (temp roots ship a `.env` but no `bootstrap/`), neither
  present = process environment only, the pre-patch behaviour — with the
  same "the real environment always wins" semantics, so an exported secret
  still beats the file and a missing `.env` stays a normal state. An
  optional `envLoader` constructor param overrides the resolution (same
  injectable-closure shape as `routeFingerprint` / `rateLimitStoreProbe`).
  Verified: full suite via `tests/run-all.php` — 649 tests / 2012
  assertions, 0 failures (616 / 1950 excluding the vendored LombokTableSheet
  tests); `doctor`, `optimize` (parity probe: 32 ids checked, 0 mismatches),
  `audit:sql` and `audit:security` all pass on a fresh smoke copy.

## v2.2.0 — Release train: DX audit D1–D18 + project ERP feedback LK-B01…B05, LK-D01…D10 (2026-12-02 → 2026-12-04)


Implements the framework-side findings from the ERP project's second
feedback round (`FEEDBACK-LOMBOKCLARION.md`: LK-B01…B05 bugs, LK-D01…D08
design/DX). Triage: every GENERAL finding (applies to all consumers) is
implemented here with locking tests (suite grew 515 → 550 tests, 1688 → 1779
assertions, green); the app-specific findings and the E-idea list are the
roadmap at the bottom. **Round 3 (2026-12-04):** project ERP adopted and verified
round 2 in full (feedback §5) and reported one new minor finding — LK-D09,
implemented below; suite is now 555 tests / 1794 assertions.
**Round 5 (2026-12-07):** ERP Fase 3 Payroll adopted the r4.2 vendor sync
(table-sheet PHP v1.0.2 drives the ledger export) and reported one new finding —
LK-D11, implemented below; suite is now 671 tests / 2107 assertions.
**Round 6 (2026-12-07):** ERP Fase 5 Keuangan & Periode adopted r4.3 drop-in
(LK-D11 closed on their side, 8 locking tests) and reported one new finding —
LK-D12 (data migrations had no sanctioned path), implemented below; suite is
now 677 tests / 2129 assertions.
**Round 7 (2026-12-07):** ERP Fase 6 Sekolah, Survey & BI adopted r4.4 (LK-D12
closed on their side: `statement()` + CLI factories wired explicitly, 6 locking
tests green; LK-D10 re-verified at 113 ids / 0 mismatch) and reported one new
finding — LK-D13 (template grammar undocumented), addressed below as
DOCS-ONLY (no framework code changed); suite stays 677 tests / 2129 assertions.
**Round 8 (2026-12-07):** ERP Fase 7 Impor Excel & Cut-over adopted r4.5
(LK-D13 closed on their side: §3b copied into their `docs/framework/`; LK-D10
re-verified at 118 ids / 0 mismatch; `RateLimit::perHour(10)` proven in their
import DoD flow) and reported one new finding — LK-D14 (controller invocation
contract + Request member access undocumented), addressed below with two
small code fixes plus docs; suite is now 684 tests / 2159 assertions.

### Round-4 addendum (2026-12-04, Fase 2 Master Data)

- **LK-D10 — dev/compiled boot parity for runtime-resolved concrete classes.** The dev container autowires concrete classes; the compiled container only knows what it compiled — so a CommandBus/QueryBus handler registered only on the bus worked in dev and threw NotFoundException in production (project ERP: 14 use-case handlers had to be listed in extraRootIds by hand; forgetting one = 500 on the optimized path only). Three-part fix: (1) `CommandBus::handlers()`/`QueryBus::handlers()` expose the registration map, and `optimize` collects handler ids from the bus (dev-container-resolved by default, explicit param optional) and adds them to the compile roots with `[root]` lines — an unreachable bus is a `[skip]` with the manual fix, not a failure; (2) `NotFoundException::forConcreteClass()` gives compiled-boot misses of existing CONCRETE classes the three real fixes (bus / extraRootIds / explicit bind) while the interface message stays byte-identical; (3) a parity probe in `optimize` resolves every candidate id (bindings + roots + bus handlers) from BOTH containers and reports `[parity]` mismatches instead of silence — externally-provided ids are installed into the probe container exactly as request boot does, so live-handle dependencies are not false positives. Report-only (exit 0); `--no-parity-probe` opts out. Suite 555 → 562 tests / 1794 → 1824 assertions; demo `optimize` now prints "32 ids checked, 0 mismatches — dev and compiled boot agree".

### Round-3 addendum

- **LK-D09 — declared CSRF exemption for token-API routes.** `Route::csrfExempt(true)` (inline, the greppable form — same discipline as LK-D06's `public()`) and `audit:security --csrf-exempt=METHOD:/path` (one-off override) silence the missing-CSRF **finding** for a mutating route that deliberately authenticates by a non-ambient credential (`Authorization: Bearer`): there is no ambient cookie, so CSRF has nothing to defend — but an UNdeclared absence keeps failing the audit, so "forgot the middleware" and "excluded on purpose" stay distinguishable. The finding message names both declaration forms; the exemption is scoped to CSRF only (an undeclared auth gap on the same route still warns, pinned by test).

- **LK-B02 — in-memory rate limiting was a silent no-op on per-request runtimes** (highest priority). The container is rebuilt on EVERY request under FPM / php -S / cgi, so `InMemoryRateLimitStore`'s counters died with the request — five failed logins never locked anything out, and nothing errored. Fixes:
  - New **`DatabaseRateLimitStore`** (`lombokclarion/security`): one generic table `rate_limit_buckets` (composite PK `bucket_key` + clock-aligned `window_started_at`), atomic upsert per driver (`ON DUPLICATE KEY UPDATE` / `ON CONFLICT DO UPDATE`), read scoped to the CURRENT window, opportunistic garbage collection. The key namespaces itself (the middleware composes `ip|method|path`; an app adds `lockout|<email>`).
  - **`ServiceFactories::rateLimitStore()` auto-picks**: memory only on long-running container runtimes (Swoole/Roadrunner/workerman/frankenphp); DB-backed otherwise, when the table exists (created by `migrate` — the demo manifest gained `CreateRateLimitBucketsTable`); memory fallback without the table, with `doctor --deep` naming the fix instead of a request 500-ing.
  - **`doctor --deep` warns** when the binding resolves to memory without a long-running runtime to justify it (LK-B02.2), and the `InMemoryRateLimitStore` docblock now states the per-request reality in full (LK-B02.3).
  - Locking test drives TWO separate PDO handles ("two requests") through the same table and asserts the count survives — plus the real 429 on attempt N+1 through `RateLimit::perMinute`.
- **LK-B01 — instance middleware in `extraRootIds` no longer fatals with a misleading hint.** The compiler's scalar-parameter error now explains the actual category error (instance middleware is a per-route value, never a container service; binding the scalar would bake one boot-time value into every request), and `optimize` auto-detects instance middleware in the route table, removes it from `extraRootIds`, and prints a `[skip]` warning instead of failing.
- **LK-B03 — migrations and seeders can have dependencies.** Both runners accept an optional factory map (`factories: [InitialUsersSeeder::class => [AdminFactories::class, 'initialUsersSeeder']]` — same array-callable shape as ServiceFactories). Default stays `new $class()` (non-breaking); the loud not-a-Seeder error keeps its message. A bootstrap-admin seeder can now receive the Argon2id hasher instead of building it inside `seed()`.
- **LK-B04 — `SchemaBuilder::execTrustedDdl(string)`**: the sanctioned escape hatch for driver-specific DDL a vocabulary can never cover — `REVOKE` (append-only hardening), `CREATE TRIGGER/VIEW/POLICY`, `EXCLUDE USING gist`, partial indexes — gated by `TrustedDdl::mark()` (DDL verbs only; `GRANT`/`REVOKE` added to the verb list). One schema decision stays in ONE place: the migration that created the table.
- **LK-B05 — doctor checks what the hasher actually requires.** The Argon2id check now tests `defined('PASSWORD_ARGON2ID')` EXACTLY (the sodium extension alone does not provide it — the old `|| extension_loaded('sodium')` let a sodium-without-libargon2 build pass doctor and still die mid-pipeline after `migrate` had run), and the fix line names `user:create` AND hashing seeders.
- **LK-D01 — `autoload.app.php`**: the PSR-4 shim reads an optional app-owned map file at the project root; adding `App\` (or any namespace) no longer edits a framework file, and moving to Composer later means deleting the shim and the map file together. Entries are normalised (trailing slash) and may override framework prefixes as an explicit escape hatch.
- **LK-D02 — `make:migration` / `make:seeder` support modular apps**: `--target=Module` selects a named target configured once in console.php wiring (`targets: [...]`), or `--dir=PATH --namespace=NS` passes the pair inline (both required together — a lone flag is an error, never a guess).
- **LK-D03 — `LazyMiddleware`**: instance middleware that carries SCALARS at boot and resolves SERVICES per request (`new LazyMiddleware(Authorize::class, ['permission' => 'audit.read'])`). Backed by a deliberately narrow `ContainerLocator` (set by `Kernel::handle()` per request; nothing else may read it). The boot-capture footgun and the class-string-can't-carry-scalars limitation are both gone; parameters match by name (then position), unsupplied class-typed parameters come from the container, missing required parameters throw an error naming the fix.
- **LK-D04 — `ViewEngine::$templateSuffix`** (optional constructor param, default `.lc.php` unchanged): an app can name templates `.view.php` without forking the engine.
- **LK-D05 — `QueryBuilder::insertOrIgnore(array): int`** with per-driver ignore clauses pinned by tests (`INSERT OR IGNORE` / `ON CONFLICT DO NOTHING` / `INSERT IGNORE`; an unknown driver is a loud error, never a plain INSERT). Idempotent seeders and dedup imports no longer hand-roll try/catch around UNIQUE violations.
- **LK-D06 — `Route::public(true)` inline declaration.** `Router::get/post/put/patch/delete` now return the Route, so `$router->post('/hooks/github', [...])->public(true)` declares "intentionally public" IN routes.php — greppable, reviewable in the same diff — and `audit:security` reads it (the CLI `--public=` flag remains as the one-off override; the warning now names both forms).
- **LK-D07 — `SchemaTypes` driver-aware column vocabulary** (`$schema->types()->pk() / timestampTz() / blob() / bool() / json() / text()`), built on the driver/grammar plumbing SchemaBuilder already had. ±20 dual-dialect tables no longer mean ±20 hand-maintained type variants. Pinned per driver by tests.
- **LK-D08 — `QueryBuilder::insert($data, returning: 'id')`** for pgsql `RETURNING` (the reliable way to read a `SMALLSERIAL` id — `lastInsertId()` on pgsql needs a sequence name). On any other driver, passing `returning` is an ERROR, not a silent ignore.

**Accepted, not implemented (roadmap — app-specific or v2.3-sized):**

- **E-01 `appendOnly`** — `execTrustedDdl` (LK-B04) now covers the REVOKE half in-migration; the QueryBuilder-level guard (update/delete throwing on append-only tables) is tracked for `lombokclarion/audit` together with E-03.
- **E-02 `DocumentNumberService`** (per-month per-type sequences, no reuse) — project ERP builds it in ADR-005; candidate for a framework-adjacent package after a second independent implementation.
- **E-03 `HashChain`** (append + verify + report) — project ERP's implementation is the reference; candidate package `lombokclarion/audit`.
- **E-04 Session↔Authenticate integration** — awaits the project ERP session policy (rotation on login, TTL, revoke-on-disable) being validated in production; integration lands after.
- **E-05 pluggable rate limiter** — LK-B02 delivered the interface seam + DB implementation (this IS the pluggable step); Redis remains the documented production binding.
- **E-06 `serve --watch`** (re-optimize on file change) — accepted for v2.3; needs a file-watch design that works identically on Windows.
- **E-07 `make:usecase`** — accepted for v2.3 (Command + Handler + bus registration scaffolding).
- **E-08 i18n Nusantara catalogs** (id-ID date/money formats) — tracked with the CLI-message i18n program (D14); the `validation` package's 24-locale pattern is the template.

Docs translations note (i18n policy): the Indonesian `docs/i18n/id/README.md` and `DEPLOYMENT.md` predate this round; their tracked-version banners are updated in the same change that refreshes them (follow-up, not blocking).

## v2.2.0 (round 1) — DX feedback response (2026-12-02)


Implements the 2026-11-30 DX audit (18 findings, D1–D18: fresh-clone failures
on Laragon/Apache/Windows + the ERP-program gizi porting lessons) on the framework
side. Every fix ships with locking tests (suite grew 465 → 515 tests,
1556 → 1688+ assertions, still green; the only skipped tests are the same
10 extension-gated ones).

- **D1 — Apache/Laragon support** (P0): `public/.htaccess` (canonical
  front-controller rewrite, dotfile block, Authorization pass-through,
  `Options -Indexes -MultiViews`) + root `.htaccess` shim for Laragon
  auto-vhost docroots (`!^/?public/` guard prevents rewrite loops; PHP still
  sees the original REQUEST_URI). Both Laragon shapes work with zero config.
- **D2 — changelog collision**: `CHANGELOG.md` moved to
  `docs/FRAMEWORK-CHANGELOG.md` (`git mv`, history preserved) so a future
  app changelog can live at the root without the case-insensitive
  CHANGELOG/changelog collision that corrupts Windows/macOS working trees.
  **D2.1**: `bin/check-case-collisions.php` compares lowercased `git ls-files`
  paths and exits 1 on a collision — wired into CI (both jobs).
- **D3/D3.1 — sub-directory installs fail loudly**: documented as unsupported
  (`docs/DEPLOYMENT.md` → "Laragon (Windows)"), and new dev-gated
  `DevInstallGuard` detects the shape from SCRIPT_NAME (cli-server exempt,
  production untouched) and returns one actionable message (vhost
  `<folder>.test` or `lombokclarion serve`) instead of a 404 stream.
- **D4 — `lombokclarion serve`**: zero-flag cross-platform dev server
  (`--host=`/`--port=`), `proc_open PHP_BINARY -S host:port -t public
  bin/serve-router.php`. Pre-flight names the classic first-run failures
  (unset APP_ENV, placeholder APP_KEY, missing sqlite file) before binding.
  The router script 404s dotfiles explicitly (public/.htaccess must never
  stream). Banner states DEV ONLY. Includes a REAL HTTP smoke test (live
  `php -S` child, `/` renders, `/.htaccess` leaks nothing, statics pass
  through).
- **D5 — Argon2id pre-check**: `user:create` verifies `PASSWORD_ARGON2ID`
  BEFORE any DB work and prints the Laragon fix (build with sodium /
  `extension=sodium` in php.ini) + `doctor` verification, instead of a raw
  SecurityException stack trace.
- **D6 — next-step hints**: `migrate`, `seed`, and `user:create` chain the
  next bootstrap step (git-style): migrate → seed or user:create → optimize →
  serve. `key:generate` already pointed at `doctor`.
- **D7 — DB_DRIVER honoured end to end** (P0): new `EnvConnection`
  (persistence) = the single env→DSN contract read by boot AND doctor:
  discrete `DB_HOST`/`DB_PORT` (defaults per driver)/`DB_DATABASE`
  (required — the error names `CREATE DATABASE ... CHARACTER SET utf8mb4`)/
  `DB_USERNAME`/`DB_PASSWORD` (EMPTY preserved — Laragon root)/
  `DB_CHARSET` (utf8mb4 default on mysql/mariadb)/`DB_DSN` full override
  (unix-socket escape hatch, prefix-checked). DSN components reject `;`, `=`,
  whitespace. `bootstrap/externals.php` honours `DB_DRIVER` (sqlite default
  unchanged) and wraps connection failures in a formatted RuntimeException
  (driver + PDO message + Start All + doctor) with `$previous` intact.
  `doctor` maps the required `pdo_*` extension from the same class and runs
  TWO live probes (server-level vs database-level DSN, 3s timeouts, both
  try/catch-wrapped). `.env.example` ships ready-copy MySQL (Laragon default),
  PostgreSQL, and an honest note that no `.env` read-replica wiring exists.
  Remaining follow-ups (unchanged): CI DB matrix, `deploy/db-roles.sql` for
  MySQL.
- **D8 — Windows shim**: `bin/lombokclarion.bat` (`php "%~dp0lombokclarion" %*`,
  CRLF via `.gitattributes`).
- **D9 — `doctor --deep`**: PHP version line (already explicit), live route
  fingerprint vs `routes.compiled.php` (mismatch FAILs — compiled boot would
  500 every request), asset-manifest vs `resources/` mtimes (stale WARNs),
  route/asset sections SKIP cleanly when artifacts or the live table are
  unavailable.
- **D10/D11 — docs**: DEPLOYMENT explains Apache-404 vs framework-404 and the
  full Laragon path; README gains the "Where is what" docs map.
- **D12 — Windows CI**: `windows` job (windows-latest, PHP 8.3, sodium et al.):
  case-collision guard, migrate+optimize, full suite, `doctor` smoke,
  `audit:security`.
- **D13 — visible stale assets**: `AssetManifest` gains
  `isManifestStale()`/`isStale()`/`staleComment()`; the layout emits
  `<!-- ASSET STALE: run lombokclarion optimize -->` (raw `{!! !!}`) in local
  mode so silent old-css is visible in view-source; `doctor --deep` reports
  the same heuristic.
- **D15 — seeder transparency**: `Seeder::description()` (static — listing
  needs no DB) and `seed --help` printing usage, determinism rules, and every
  manifest seeder with its description; `make:seeder` stubs carry a
  fill-me-in description.
- **D16 — E2E methodology**: the "login works but the first authenticated page
  500s" class is guarded by the new real-HTTP smoke test pattern (see
  ServeCommandTest) — unit-green suites miss exactly this combination.
  (App-level SuperAdmin/program gizi binding fix lives in the application repo.)
- **D17 — driver-aware DDL quoting** (P0): `SchemaBuilder` quotes every DDL
  identifier through the ACTIVE driver grammar (`GrammarFactory`): backticks
  on mysql/mariadb — ANSI double quotes are string literals under MySQL's
  default sql_mode, so every migration used to be a syntax error there;
  sqlite/pgsql output stays byte-identical (pinned). New `driver()` +
  `quoteColumn()` for hand-written constraint fragments (reserved word
  `key`). `dropIndex()` and `migrationsAreTransactionalByDefault()` treat
  mariadb as mysql's sibling (in-array, not `!==`). Parser-level test:
  framework migrations execute FOR REAL on a live engine using the mysql
  grammar.
- **D18 — lazy CLI binding** (P1): `services.php` binds `PDO` and
  `ConnectionManager` as LAZY singletons (one memoized externals load — one
  handle), so `doctor`/`key:generate` never touch a dead server; web boot in
  `public/index.php` stays eager on purpose. `doctor` no longer prints a fix
  hint after a PASSING check ("[OK] extension openssl → Enable it in php.ini"
  read like a bug). Locking test: the container boots against a dead server
  and only the resolve surfaces the formatted failure.

## Unreleased on the canonical repo (≤ 2026-11-28) — Onboarding & Windows hardening


Filed after a real fresh-clone failure report (Laragon / Windows / PHP 8.3.30:
`GET /` → 500, Avast quarantining `tests/run-all.php`, 1 test failure, teardown
warnings). Root cause of the 500 reproduced exactly in a controlled environment:
the #44 guard correctly refused to boot (`APP_KEY is missing, still the repo
default...`), but the only documented fix (`openssl rand -hex 32`) is not
available on a default Windows PATH and the copied `.env.example` was never
loaded — the framework had no `.env` loader at all, so `cp .env.example .env`
did nothing and the actionable message lived only in `storage/logs`.

- **`.env` loader** — `bootstrap/env.php`, required from `autoload.php` before
  any config read. Conventional semantics: real environment always wins
  (the harness contract `putenv('APP_ENV=testing')` before autoload stays
  authoritative), `KEY=VALUE` / `export` / quotes / comments / BOM tolerated,
  no interpolation, malformed lines skipped. `.env.example`'s claim that
  "either keep this .env, or inline them" is now TRUE instead of aspirational.
- **`lombokclarion key:generate`** — Windows-safe APP_KEY bootstrap
  (64 hex chars from `random_bytes`). Creates a bootable `.env`
  (`APP_ENV=local` + key) in one command; refuses to overwrite an existing key
  without `--force`; `--force` warns that rotation invalidates every HMAC;
  `--show` prints for pipelining into a secret manager; the secret is never
  echoed by default; preserves an author-written `APP_ENV`.
- **`lombokclarion doctor`** — first responder for a 500 whose message is only
  in the log. Checks PHP version, the extensions the framework loads,
  Argon2id availability (WARN — the web app serves without it), `.env`
  presence, APP_ENV/APP_KEY judged by the SAME rules as
  `ServiceFactories::appKey()` (key value never printed), sqlite DB existence
  + writability, `storage/` + `storage/logs/` writability, and compiled
  artifacts (WARN). Exit 1 names each fix.
- **500 page points at the fix** — a static hint (log path, `doctor`,
  `.env.example`) added to `errors/500`; zero environment detail leaves the
  HTTP surface, the hint is content-free about the deployment.
- **LoggingTest made OS-deterministic** — the "mkdir fails" case used
  `/proc/nope/app.log`, which on Windows resolves to `C:\proc\nope\app.log`
  and the recursive mkdir SUCCEEDS there ("Expected exception was never
  thrown"). The impossible parent is now an existing FILE, which fails
  `mkdir()` on every OS. Failure observed on Laragon/PHP 8.3, not guessed.
- **Windows-safe SQLite teardown** — ConnectionManagerTest/MultiTenancyTest
  unlinked `.sqlite` files while cached PDO handles were open; Windows locks
  them (`Resource temporarily unavailable`) and spammed teardown warnings.
  New shared helper `tests/Support/TempDirCleanup.php` releases holders, then
  deletes with a bounded retry that absorbs AV-scanner holds; leftovers are a
  STDERR note, never a failure.
- **MultiTenancyTest null-safe echo controller** — the no-tenant-middleware
  route test raised "Attempt to read property id on null" twice per run;
  the controller now uses an explicit null-safe branch with unchanged
  assertions.
- **favicon.ico + `<link rel="icon">`** — removes the perpetual 404 in dev
  server logs.
- **README** — quick start now leads with `key:generate` + `doctor`; links
  `docs/HOW-TO.md` (Laragon/Windows setup, antivirus exclusion, php.ini
  cleanup, troubleshooting table).
- Verified: 552 tests / 1744 assertions, 0 failures on PHP 8.4.23 & 8.5.8;
  465/1556 (+10 skipped: argon2-dependent) on 8.3.32; full ci.yml simulation
  30/30; end-to-end `GET /` 500 → `key:generate` → 200; the new suites cover
  the loader semantics, both commands' exit codes, and the never-print-key
  guarantee.

## 1.0.0
Built in 7 staged passes (full detail: docs/AUDIT-TRAIL.md).

- **Stage 1** — Core: Container (+AOT compiler → zero-reflection CompiledContainer),
  Http, Routing (+Fpm/Function/Swoole adapters), Bus, Config compiler, Persistence
  (bound-params-only QueryBuilder, migrations manifest), View (auto-escaping),
  Console (migrate/optimize/audits), Security (Argon2id/CSRF/RateLimit/Headers/
  AES-GCM/FormRequest), Testing (fakes, ColdStartTest), example Widget app,
  domain-boundary checker. 67 tests.
- **Stage 2** — LombokCSS starter kit: vendored upstream dist, quiet-editorial theme
  extension, Theme/AssetPublisher/AssetManifest/StaticAssetsMiddleware, HTML pages.
  Fixed real Kernel bug: global middleware now wraps routing (runs on 404). 77 tests.
- **Stage 3** — Multi-tenancy (§11), Queue/Worker (§12), QueryBuilder joins/groupBy. 97 tests.
- **Stage 4** — EagerLoader (N+1), optional packages active-record & facades
  (forbidden-layers enforced). 110 tests.
- **Stage 5** — TokenScanner (tokenizer-based audit:sql), --explain, Plugin system,
  work-command wiring fix. 122 tests.
- **Stage 6** — LombokCharts dashboard (script-breakout-safe JSON embedding). 124 tests.
- **Stage 7** — Deployment tooling: Dockerfile (base/worker/cloudrun), compose,
  nginx, systemd, GitHub Actions CI, deployment guide for GitHub/VPS/Docker/GCP/AWS/DO.
  124 tests.
- **Stage 8** — Gap closure: `lombokclarion/phpstan-rules` extension package
  (raw-SQL + domain-boundary AST rules) and `deploy/db-roles.sql` least-privilege
  Postgres template. 124 tests.
- **Stage 9** — `lombokclarion/auth`: stateless HMAC session tokens (TokenIssuer),
  AuthManager on the existing PasswordHasher + RequestContext (no static Auth::user()),
  Authenticate/Authorize middleware, hand-registered RBAC Gate + policies, and four
  migrations. Extends audit:security to warn on unauthenticated mutating routes
  (--public / --strict). Fixes a latent bug where RequestContext was resolved fresh per
  get() (#35) and widens ContainerInterface with instance()/hasInstance(). 186 tests,
  auth exercised end-to-end through the Kernel. See AUDIT-TRAIL #34–37.
- **Stage 8c** — Ran the two gates that had never been executed (PHPStan, `composer
  install`) and fixed what they found: a variable-indirection bypass in both SQL audits,
  `audit:sql` never scanning `packages/`, 8 false positives, and three packages missing
  from `composer.json`. Adds `TrustedDdl`, `phpstan.neon`, `audit:sql --exclude`, and CI
  steps for PHPStan + a shim-free Composer run. 144 tests. See AUDIT-TRAIL #28–33.
- **Stage 8b** — i18n: `lombokclarion/i18n` (Translator, DetectLocale middleware, 24 world-language catalogs, CI-assertable missing-key tracking). 131 tests.
- **Stage 10** — Multi-database ConnectionManager (typed ConnectionConfig: dsn /
  provided / {database} template; lazy, cached), read/write split (identity when
  unconfigured), Grammar seam (AnsiGrammar/MySqlGrammar — quoting only, validation
  unchanged; QueryBuilder + EagerLoader), TenantAwareConnection delegates through
  the manager, `migrate --connection=`. 214 tests.

- **Stage 11** — `laravel-flavor` preset (`LaravelFlavor::enable($container)`: one
  greppable line wiring facades incl. new Auth/DB, AR connection via ConnectionManager
  write side, returned default middleware; `disable()` undoes it; forbidden-layers
  applies), compiled routes (`optimize` → routes.compiled.php match index with
  order-sensitive staleness fingerprint; lazy Route regex; worst-case 500-route match
  ~0.036ms vs 0.5ms budget), `paginate()` (data+meta, clamped page / throwing per_page),
  typed route params (`{id:int}` narrows AND casts). 235 tests.
- **Consolidation pass** — cold-boot benchmark (benchmarks/: methodology +
  measured ~3.2ms dev / ~3.4ms optimized, Laravel counterpart script pending
  same-machine run; comparative claim annotated as qualified) which surfaced
  findings #40–43: compiled container/config were write-only artifacts (now
  loaded by public/index.php via shared bootstrap/externals.php), RequestContext
  explicit + Authenticate lazy class-string + AuthController in compiled roots,
  user:create command + NOT NULL VARCHAR PKs (silent NULL-id login bug),
  Request header keys normalized at construction (#34's documented trap
  disarmed). CompiledBootParityTest boots BOTH paths end-to-end; CI builds
  artifacts before the suite. Stage 12 draft documented internally. 240 tests.
- **Stage 12** — `lombokclarion/validation`: typed rule vocabulary (no pipe-string
  DSL), validate+canonicalize in one step (int/bool/DateTimeImmutable casts,
  rollover dates rejected), whitelist output, all-violations collection,
  FormRequest<TDto> with explicit map() (zero reflection), ValidationException
  implements RendersResponse → Kernel 422 (other exceptions still bubble),
  validation.* messages in all 24 i18n catalogs. 257 tests.
- **Deploy checklist** — pre-deploy walk of the shipped artifact surfaced #44
  (silent fallback to the public dev HMAC key in production → appKey() boot guard,
  unset APP_ENV counts as production) and #45 (down() authored everywhere,
  executable nowhere → MigrationRunner::rollback + migrate:rollback command +
  written rollback runbook, backup-before-migrate first). DEPLOYMENT.md gains the
  first-admin user:create step; .env.example documents LOMBOKCLARION_PASSWORD.
  262 tests.
- **First consumer application (stage-1 port)** — #46: whereNull()/whereNotNull() (IS NULL
  inexpressible via bound params; dedicated methods, 'is' operator stays rejected).
  Open packaging gap: validation.* catalogs should ship with the package. 263 tests.
- **Validation i18n packaging** — #47: validation.* catalogs (24 locales) now ship
  inside lombokclarion/validation behind `Lang::catalog()` (explicit loader,
  hardcoded LOCALES, hard error on unknown locale); app catalogs keep app keys
  only and may override by addCatalog() order. New parity + no-smuggling gates.
  265 tests.
- **Stage 13** — `lombokclarion/storage`: `Storage` interface + `LocalStorage`
  (relative paths only, `assertSafePath()` hard-errors on traversal; missing
  get/delete are errors, not nulls; `store()` = generated random name +
  caller-explicit validated extension — the client filename touches nothing),
  `UploadedFile::moveTo()` (provenance-aware: move_uploaded_file for SAPI
  uploads, rename otherwise; single-shot), `Rule::file(mimes)->maxBytes()`
  (mime sniffed from BYTES via finfo, never the client header), FormRequest
  merges `$request->files` (UPLOAD_ERR_NO_FILE = absent, so nullable() works),
  validation.file.* keys in all 24 catalogs. 286 tests.
- **PHPStan level 0 → 5 + publishing** — worked off the parked static-analysis
  backlog (ConfigCompiler match default, a ViewCompiler `@extends` docblock parse
  error, a variadic `@param`, a redundant loop condition, `self::` on a private
  method, a write-only property) and set `treatPhpDocTypesAsCertain: false` so the
  framework's deliberate boundary guards aren't read as dead; three stub/inference
  limitations carry sited `@phpstan-ignore` reasons, not blanket suppression. CI
  inherits level 5 (it runs `analyse -c phpstan.neon` with no `--level`). Resolved
  the parked monorepo-vs-split decision (docs/PUBLISHING.md): monorepo canonical,
  read-only `git subtree` splits to `codinglombok/*` feed Packagist under the
  `lombokclarion/*` vendor — `bin/split-package.sh` + `.github/workflows/split.yml`
  (verified against a local mirror). `.gitignore` completed for generated assets +
  upload dir. Still 286 tests, all four gates green.
- **Stage 15 — first upstream consumer fixes** — First real consumer
  application tested the framework on
  live work and reported omissions & hazards. Nine targeted fixes applied:
  (1) Middleware docblocks widened to support instance objects + `public/` entered
  PHPStan paths (U-S1-1); (2) index creation/drop API added (U-S1-4), countBy()
  for GROUP BY queries (U-S1-5); (3) `roleLazy()`/`permissionLazy()` break the
  boot-context trap (#41) via per-request resolution (U-S2-1); (4) TokenIssuer
  nonce added, 3-field → 4-field format with legacy compatibility (U-S2-3);
  (5) Request captures REMOTE_ADDR, RateLimit keyed ip-first (U-S2-2);
  (6) TokenStore contract documented (remember un-revokes); (7) phpstan-rules
  moved require→suggest (U-S1-2); (8) branch-alias 2.2.x-dev (U-S1-3);
  (9) local-dev runbook in DEPLOYMENT.md (U-S1-6). PhpStan L5 @docblock narrowed
  (F-15-11) to resolve `: callable` vs native `Closure`. **286 tests** (282 baseline
  + 4 new auth nonce/revoke/legacy tests; 5th case folded into existing malformed
  test), all four gates green, both autoload paths verified.
- **Relicense MIT → Apache-2.0 + release playbook** — `LICENSE` (Apache-2.0 full
  text), new `NOTICE`, and `"license": "Apache-2.0"` across all 19 `composer.json`
  + `package.json` via the idempotent `bin/relicense.sh` (reversible). Vendored
  `resources/` assets (LombokCSS, LombokCharts) stay MIT — recorded in `NOTICE`.
  `docs/RELEASE-PLAYBOOK.md` covers Packagist vs GitHub-Packages vs npm, the two
  release-history strategies (forward-only vs authentic staged-checkpoint replay
  via `bin/replay-checkpoints.sh`), Packagist registration, and the npm-badge
  reality (assets only). Still 286 tests, all four gates green.
- **Stage 16 (slice A) — migration tooling** — `migrate:status` (read-only
  ran/pending report per manifest entry, in manifest order, off the write side;
  `--strict` makes pending a failing exit code like `audit:security --strict`;
  applied-but-unmanifested migrations reported as orphans and always exit 1,
  since that is precisely what `MigrationRunner::rollback()` cannot run) and
  `make:migration ClassName [--table=NAME]` (stub always authors `down()`;
  target dir + namespace are constructor config, not discovery; class/table
  names validated at the boundary; never overwrites; **never edits
  `bootstrap/migrations.php`** — §2.5 keeps registration explicit and migration
  order is a decision a generator cannot make, so it prints the lines to paste).
  Verification of the cp-56 artifact itself surfaced F-16-01 (`.github/` absent
  from the delivery zip while four docs reference its workflows), F-16-02
  (reconciliation decision 5 offers `split.yml`, which is missing), and F-16-03
  (`ext-mbstring`/`ext-fileinfo` undeclared — 10 ValidationTest cases fail on a
  PHP build without mbstring). **300 tests** (286 + 14), gates 1–3 green;
  PHPStan unverified in that environment (F-16-04). See
  docs/audits/STAGE-16-migration-tooling.md.
- **Stage 17 (slice A) — error pages + logging** — new package
  `lombokclarion/log`: `LogLevel` (RFC 5424 enum), `Logger` + `LogsConveniently`,
  `LogRecord`, `ChannelLogger`, `LogHandler`/`LogFormatter` seams,
  Stream/InMemory handlers, Json/Line formatters, `NullLogger`. Context
  redaction runs inside the logger before any handler sees a record and has
  **no off switch** (F-17-04) — the leak shape is `log('failed', $request->all())`,
  not someone typing a password, so redaction that must be remembered is
  redaction that gets forgotten once, which is all it takes. Handlers are
  isolated from each other, since the moment a handler breaks is the moment the
  record matters most (F-17-05). Rotation is by date in the filename rather than
  by size, because size-based rotation renames files other FPM processes hold
  open (F-17-06).

  Error handling: `ErrorHandler`, `ErrorPageRenderer`, `ExceptionReporter`,
  `PlainErrorPageRenderer`, `ViewErrorPageRenderer`, and `errors/`
  templates for 404/403/500/generic. **`ErrorPageRenderer` takes a status code,
  not a Throwable** (F-17-08) — everything reaching the handler is still a 500,
  so no exception-class-to-status registry exists anywhere, which is the
  property `RendersResponse` was written to protect; a `RendersResponse`
  exception still renders itself and is not logged as a crash. `$debug` gates
  the data rather than the template (F-17-09), and `debugEnabled()` is
  asymmetric: `APP_DEBUG` can turn debug off locally but cannot turn it on
  outside a local environment, and an unset `APP_ENV` reads as production
  (F-17-10). The renderer ladder ends in a view-free renderer because the usual
  reason an error page fails is that the view layer is what broke (F-17-11).
  `Kernel`'s new `?ErrorHandler` defaults to null = the exact pre-Stage-17
  contract (F-17-13).

  An exhaustive dependency audit closed **F-16-11** (`ext-pdo` in `auth`, `bus`,
  `console`, `laravel-flavor`) and found the same bug twice more, both
  pre-existing: **F-17-01** (`view` imports `Http\{Middleware,Request,Response}`
  while declaring only `php`) and **F-17-02** (`console`→`bus`,
  `facades`→`bus`+`security`). All fixed; **F-17-15** records that no gate
  enforces this, which is why it keeps recurring.

  **377 tests** (333 + 24 + 20), gates 1–3 green with no new `audit:security`
  warnings; PHPStan still unverified here. See
  docs/audits/STAGE-17-errors-logging.md.
- **Stage 16 (slice B) — seeding framework** — `Seeder` interface,
  `SeederRunner`, `SeedContext`, deterministic `Factory`, an explicit ordered
  manifest at `bootstrap/seeders.php`, and three commands: `seed`,
  `seed:status`, `make:seeder`. Seeders are **tracked** in a `seeders` table
  rather than re-run every time, so run-once is structural and `seed` is safe
  beside `migrate` in a pipeline (F-16-13); each seeder's DML and its tracking
  row commit in **one transaction**, so "recorded as seeded" and "actually
  seeded" cannot disagree — which is why `Seeder`, unlike `Migration`, has no
  `runsInTransaction()` hook (F-16-14). `Factory` has no unseeded constructor
  and draws from an explicitly named `Mt19937` engine, and `seed` echoes the
  seed on every run so any run can be reproduced (F-16-15); generated addresses
  are fixed to the reserved `.invalid` TLD (F-16-16). `--force` requires
  `--only=ClassName`, so the destructive case is never the shortest thing to
  type (F-16-17), and a forced re-run at the same seed collides and rolls back
  rather than duplicating — with an explanation attached, since the driver only
  says "constraint violation" (F-16-18). `seed:status` mirrors `migrate:status`
  including `--strict` and orphan handling (F-16-19/20); `make:seeder` carries
  the same guarantees as `make:migration` and likewise never edits the manifest
  (F-16-21). **F-16-03 closed** (`ext-mbstring`/`ext-fileinfo` declared in root
  and validation, `composer.lock` re-synced). Inventorying that fix surfaced
  **F-16-11**: `auth`, `bus`, `console` and `laravel-flavor` use PDO without
  declaring `ext-pdo` — recorded, not applied. A contents audit of the packaged
  artifact then closed two more: **F-16-22** (`lombokclarion/auth` was declared
  only in `require-dev` while `app/` and `bootstrap/` import it directly —
  moved to `require`; note that the first write-up of this finding claimed
  `--no-dev` would fatal at boot, which testing disproved, since
  `laravel-flavor` pulls auth transitively) and **F-16-23** (the `framework`
  metapackage was the only one of 19 without a path repository entry).
  **333 tests** (300 + 33), gates 1–3 green with no new `audit:security`
  warnings; PHPStan still unverified here.
