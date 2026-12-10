# Changelog

> All notable changes to LombokClarion. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
> versioning: SemVer (lockstep across all `lombokclarion/*` packages — see
> [docs/adr/0005-lockstep-semver-monorepo.md](docs/adr/0005-lockstep-semver-monorepo.md)).
>
> **Where the detail lives:** the itemized, per-finding framework log is
> [`docs/FRAMEWORK-CHANGELOG.md`](docs/FRAMEWORK-CHANGELOG.md) (one section per
> release, each carrying the LK-IDs it closes and the suite counts). This root
> file is the index; feedback provenance is
> [`docs/FEEDBACK-LOMBOKCLARION.md`](docs/FEEDBACK-LOMBOKCLARION.md).

## [Unreleased] — Packagist-only release pipeline (2026-12-10)

LombokClarion is a PHP framework, so its only release registry is
**Packagist** (via the `split.yml` subtree mirrors). The npm / GitHub
Packages publishing automation is retired — decision recorded in
`docs/RELEASE-PLAYBOOK.md` §4/§6, now implemented in the workflows:

- **Removed `.github/workflows/npm-publish.yml`** — published the repo's
  dev-tooling manifest to npmjs.org on Release published (required an
  `NPM_TOKEN` that was never configured). `package.json` is asset-refresh
  tooling, not an npm distribution of the framework — its own description
  says "npm is only used to refresh the vendored dist files".
- **Removed `.github/workflows/publish.yml`** — the manual npm-publish
  fallback for the same wrong target.
- **Removed `.github/workflows/publish-packages.yml`** — pushed the
  framework to 5 GitHub Packages registries on every `v*` tag (npm GPR,
  ghcr.io, Maven webjar, NuGet, RubyGems). None of these is a PHP
  distribution channel, and Docker deployments build/push per target
  straight from the Dockerfile (`docs/DEPLOYMENT.md` §3–§5) — no prebuilt
  registry image needed.
- **`package.json` hardened** — `"private": true` makes `npm publish`
  structurally impossible (the framework's own "safe by construction"
  rule applied to its release tooling); the publish-only `"files"`
  manifest is gone. Dev tooling (esbuild/prettier/assets:update) unchanged.
- **Release per tag is now one path** — push `vX.Y.Z` after green CI →
  `split.yml` mirrors all 30 package subtrees and the tag to the read-only
  `codinglombok/<pkg>` repos → Packagist serves `lombokclarion/*` in
  lockstep. One-time prerequisites: `SPLIT_TOKEN` secret, the 30 mirror
  repos, Packagist registration + auto-update webhook (`RELEASE-PLAYBOOK`
  §3). `NPM_TOKEN` is no longer needed anywhere. If the framework is ever
  ported to Rust or another language, that ecosystem's registry workflow
  gets added then — not before.
- **Docs aligned** — RELEASE-PLAYBOOK §4/§6, ARCHITECTURE-MAP §10 (also
  fixed the wrong "publish.yml = Tag-triggered Packagist publish" row),
  PROJECT-SUMMARY, DEPLOYMENT.md EN + ID.

## [Unreleased] — onboarding & Windows hardening (on the canonical repo `main`, ≤ 2026-11-28)

Work that predates the release train and has not yet been its own tag on the
canonical repo: Laragon/Windows onboarding, case-collision guard, deep
doctor checks. Detail: [docs/FRAMEWORK-CHANGELOG.md §"Unreleased on the canonical repo"](docs/FRAMEWORK-CHANGELOG.md).

## [2.6.2] — SonarCloud Quality Gate: 14 security vulnerabilities resolved (2026-12-11)

### Security

- SonarCloud Quality Gate on `main` failed on `new_security_rating = 4 (D)`
  vs threshold 1 (A): 14 open vulnerabilities accumulated in the
  v2.2.0-v2.6.1 new-code window. All 14 are fixed in this release; the Gate
  returns to OK.

### Fixed

- `FileCacheDriver::path()` and `ViewEngine::ensureCompiled()` no longer
  hash cache keys / view names with sha1 and md5 (php:S4790, CRITICAL) —
  both use `hash('sha256', ...)` now. On-disk cache/compiled paths change;
  files regenerate automatically (filemtime freshness check for views,
  plain miss-and-write for cache).
- `Dockerfile` builds from an explicit runtime allow-list instead of
  `COPY . .` (docker:S6470, CRITICAL): app, autoload.php, bin, bootstrap,
  composer.json/lock, config, packages, public, resources, storage —
  docs/, examples/, tests/, deploy/ and .github/ never enter the image.
  `.dockerignore` stops excluding `public/assets`, which the Dockerfile
  chowns and serves (the exclusion broke every `docker build` at chown).
- Workflow hardening (githubactions rules, MAJOR): third-party actions
  pinned to full commit SHAs — `shivammathur/setup-php` (ci.yml, both
  jobs), `super-linter/super-linter`, `stefanzweifel/git-auto-commit-action`,
  `microsoft/security-devops-action` (S7637 x5); pages.yml moves
  `pages: write` + `id-token: write` from workflow level down to the deploy
  job that needs them (S8233 x2); the docs build pins `markdown==3.11.4`
  wheels-only (`--only-binary :all:`, S8541+S8544); fix-code.yml runs
  `npm ci --ignore-scripts` (S6505).
- `serve` keeps its local dev-server URL on plain HTTP with a NOSONAR
  marker + rationale (php:S5332, MINOR) — production TLS terminates at the
  nginx/FPM/serverless edge (docs/DEPLOYMENT.md).
- Suite: unchanged (fixes touch cache-path hashing and build/pipeline
  config only; caches and compiled views regenerate on next run).

## [2.6.1] — CI-gate compliance (2026-12-08)

### Fixed

- `SchemaBuilder::dropTable()` passes through `TrustedDdl::mark()` (sprintf
  + quoted identifier, behavior-identical) — the framework's own
  `audit:sql packages` CI gate is green again (it flagged the bare
  concatenation form on every build since round 1).
- The windows CI job runs `key:generate` before the `doctor` smoke — a bare
  checkout has no `.env`, and `doctor` (correctly) fails without one; the
  step can now pass and regains its meaning as an environment smoke test.
- Suite: 684 tests / 2159 assertions, no test changes.

## [2.6.0] — LK-D14 controller invocation contract + Request member access (2026-12-07)

- `Kernel::dispatch` enforces the `($request)`-only invocation contract with
  a reflection guard naming the exact fix per parameter
  (`$template → $request->attribute('template')`).
- `Request::__get`: `ip` compat shim → `ip()`; any other unknown property
  throws `LogicException` (a 500, never a contaminated 200).
- `docs/HOW-TO.md` §3c "Controller & route params".
- Suite: 684 tests / 2159 assertions. Tree = build `r4.6`.
  Detail: [docs/FRAMEWORK-CHANGELOG.md §v2.6.0](docs/FRAMEWORK-CHANGELOG.md).

## [2.5.1] — LK-D13 template grammar, docs-only (2026-12-07)

- `docs/HOW-TO.md` §3b "Template syntax — grammar view": directives,
  auto-escape/raw rules, concat `.`, no `@php` by design, the FQCN
  raw-output rule. No framework code changed (suite stays 677 / 2129).
  Tree = build `r4.5`.

## [2.5.0] — LK-D12 sanctioned data migrations (2026-12-07)

- `SchemaBuilder::statement($sql, $bindings)` — DML with mandatory
  placeholders, the DML sibling of `execTrustedDdl()`.
- `MigrateCommand`/`SeedCommand` accept the `factories` map.
- Suite: 677 tests / 2129 assertions. Tree = build `r4.4`.

## [2.4.0] — LK-D11 QueryBuilder alias FROM / selectAs / aliased joins (2026-12-07)

- `new QueryBuilder($pdo, 't', alias: 'wa')`, `selectAs([...])`,
  `join(..., alias:)` — projections expressible on the builder again.
- Suite: 671 tests / 2107 assertions (+8 `LkFeedbackD11Test`).
  Tree = build `r4.3`.

## [2.3.0] — Vendor sync (2026-12-06)

- LombokCSS v0.1.13 → v0.1.14; LombokCharts v0.1.0 → v0.1.10 (post-audit);
  `packages/table-sheet` PHP port at TypeScript v1.0.2 parity (+14 tests).
- Suite: 663 tests / 2076 assertions. Tree = build `r4.2-sync`.

## [2.2.1] — Adoption verification: doctor mirrors the boot .env load (2026-12-06)

- `DoctorCommand` loads `rootDir/.env` via `bootstrap/env.php` before
  judging APP_ENV/APP_KEY/DB_*; optional `envLoader` override. Bugfix-only.
- Suite: 649 tests / 2012 assertions. Tree = build `r4.1`.

## [2.2.0] — Release train: DX audit D1–D18 + project ERP feedback rounds 1–4 (2026-12-04)

- Rounds 1–4 merged: DX audit response (D1–D18), LK-B01…B05 (compiler,
  rate limiting, runners, trusted DDL, doctor exactness), LK-D01…D10
  (autoload.app.php, make:* modular, LazyMiddleware, templateSuffix,
  insertOrIgnore/returning, Route::public/csrfExempt inline, SchemaTypes,
  compiled-boot parity with the optimize probe).
- Suite: 562 tests / 1824 assertions at the tag point.
  Detail: [docs/FRAMEWORK-CHANGELOG.md §v2.2.0](docs/FRAMEWORK-CHANGELOG.md)
  (rounds 1–4 with every LK-ID itemized).

## [2.1.0] / [2.0.0] — historical line (canonical repo, ≤ 2026-11-28)

`v2.1.0` shipped pointing at the same commit as `v2.0.0` — recorded as the
precedent behind the "a tag is only ever cut on a NEW commit" rule
([ADR-0005](docs/adr/0005-lockstep-semver-monorepo.md)). Contents: the
monorepo/packaging era of the framework (see the release playbook and the
audits under `docs/audits/`).

## [1.0.0] — first complete framework (staged passes)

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

- **Vendor sync (2026-12-06, r4.2)** — adopted the fixed upstream artifacts referenced by
  the integrator feedback docs; three syncs in one pass. **(1) LombokCSS v0.1.13 → v0.1.14**
  (FEEDBACK-LOMBOKCSS CS-D01/D02/D03/D05 + the audit's critical dark-overlay fix): vendored
  dist now carries the `:lang()` typography hook, per-theme `color-scheme` + auto-dark
  preset pairs behind a `:where()` guard (intrinsically-dark presets no longer collapse
  under an OS-dark generic overlay), `@page` A4 print setup, and a version banner inside
  the artifact; `optimize` re-published the content-hashed copy
  (`lombok.min.17ed777e6310.css`). The quiet-editorial preset stays framework-side
  (upstream adopted it into the community registry, not the bundle). **(2) LombokCharts
  v0.1.0 → v0.1.10 (post-audit build)** — the LC-D01/D02/D03 fix set: `config.format`
  per-chart formatter hooks + `Intl` factories (`intlCurrency('id-ID','IDR')`), fail-loud
  data validation plus a public `validate()`, `toPNG(scale)` print export, and
  `prefers-reduced-motion` honored; re-published as
  `lombok-charts.umd.min.ad1a8cbf92c6.js`. **(3) table-sheet PHP port synced to upstream
  TS v1.0.2 behavior** (FEEDBACK-LOMBOKTABLESHEET TS-D01/D02/D03/D05 — upstream ships
  these only on the TS side, PHP/Go land in its v1.1.0, so the port was applied here from
  `formats/coerce.ts` + `csv.ts`): new `Formats\Coerce` with locale-aware
  `parseLocaleNumber` (strict 3-digit grouping — id-ID `1.234.567,89` now imports as
  1234567.89 instead of a string), `coerceCell`, `sniffDelimiter`, `stripBom`;
  `CsvCodec::decode` gained non-breaking named params (`locale` now actually drives
  coercion, `coercion: 'none'` for master data, per-column `columnTypes` overrides
  producing `ImportWarning{row, col}`, `delimiter: 'auto'`, a `maxRows` guard defaulting
  to 2,000,000) and always strips a leading UTF-8 BOM; `encode` gained opt-in
  `escapeFormulas` (`'`-prefix on `=`/`+`/`-`/`@` string cells, numbers untouched) and
  `bom`; decode still can never produce formula cells (pinned by test). 14 locking tests
  mirror upstream `formats.test.ts`. **663 tests / 2076 assertions green** (was
  649/2012); container parity probe 32 ids, 0 mismatches.

- **LK-D11 (2026-12-07, ERP Fase 3 Payroll)** — `QueryBuilder` join projections:
  `new QueryBuilder($pdo, 'worker_attendance', alias: 'wa')` renders
  `FROM "worker_attendance" AS "wa"` (alias validated like any identifier,
  SELECT only — insert/update/delete keep the bare table), `selectAs(['wa.id' =>
  'id', 'w.full_name' => 'worker_name'])` renders properly-split aliased columns
  (`select('wa.id AS id')` quoted the whole string as ONE identifier), and
  `join()/leftJoin(..., alias: 'w')`. Invalid identifiers (spaces, dots, quotes
  in aliases) still throw `QueryException`; ERP's exact 4-table Fase-3
  projection is pinned end-to-end on SQLite plus the MySQL-grammar variant
  (8 tests in `tests/LkFeedbackD11Test.php`). Drop-in verified against ERP
  v0.4.0: its 104-test suite stays green with only `QueryBuilder.php` copied
  over — TD-30 (raw-PDO projection workarounds) can move back onto the
  builder. **671 tests / 2107 assertions green**; doctor / parity probe (32
  ids, 0 mismatches) / `audit:sql` / `audit:security` all pass on a fresh
  smoke copy.

- **LK-D12 (2026-12-07, ERP Fase 5 Keuangan & Periode)** — data migrations
  get a sanctioned path. `SchemaBuilder::statement(string $sql, array
  $bindings = []): int`: trusted, placeholder-bound DML — the DML sibling of
  `execTrustedDdl()` (which correctly rejected `INSERT INTO new SELECT …`
  backfills, while the PDO itself stayed private). Rules mirror the DDL hatch:
  every dynamic value is a bound parameter, nothing user-supplied, migration
  code trusted; static literals in migration SQL stay fine. Because binding
  IS the safe path, the call site passes `audit:sql` without a marker; the
  return value (affected rows) lets a backfill assert its own progress.
  `MigrateCommand` and `SeedCommand` now carry the round-2 (LK-B03)
  `factories` map that the CLI previously dropped — a migration with a
  constructor dependency (PDO for a backfill, hasher, clock) is runnable from
  the CLI for the first time; manifests stay plain ordered class-string lists.
  `TrustedDdl::mark()`'s rejection message now points at the new door. The
  exact LK-D12 scenario is pinned by 6 tests (`tests/LkFeedbackD12Test.php`):
  the SQLite table-rebuild migration (CREATE → backfill → DROP → RENAME,
  transactional, idempotent, post-rebuild NOT NULL enforced), statement()
  binding discipline incl. quotes inside values, the rejection-row-count
  proof, and both commands' CLI factories paths plus non-breaking defaults.
  **677 tests / 2129 assertions green**; doctor / `audit:sql` /
  `audit:security` (4 standing advisories, no issues) / container parity
  probe pass.

- **LK-D13 (2026-12-07, ERP Fase 6 Sekolah, Survey & BI — docs-only)** — the
  template grammar is now documented (§3b "Template syntax" in
  `docs/HOW-TO.md`); until now it lived only in the `ViewCompiler` docblock,
  and ERP Fase 6 hit exactly the two undocumented traps: `@php … @endphp`
  does not exist (unknown `@` tokens pass through as literal text — the
  block never executed and surfaced verbatim in the page), and `.` is the
  concat operator (Blade's `~` is a hard `ParseError`). The section covers —
  every claim verified by execution on this build — the two echo forms
  (`{{ }}` always escapes `ENT_QUOTES`/UTF-8/null-safe; `{!! !!}` is raw and
  flagged by the default-on `audit:sql` scan unless the expression contains
  `Safe::mark(`), the full directive list with parenthesised arguments and
  the exact `Unbalanced parentheses` ViewException, `@include` scope
  inheritance, dot-to-directory view names and the LK-D04 template suffix,
  the controller-builds-JSON/thin-template pattern mirroring
  `resources/views/dashboard.lc.php`, and the two raw-output rules an app
  team learned the hard way: raw echoes must use the FQCN
  `\LombokClarion\View\Safe::mark()` (compiled views have no namespace —
  bare `Safe::` is `Class "Safe" not found`), and `Safe::mark()` is a review
  marker, not a filter. Unknown-directive detection was deliberately NOT
  added: any `@word` can be legitimate template text (email, CSS `@media`),
  so the pass-through failure mode stays and is now documented. No framework
  code changed; suite unchanged at 677 tests / 2129 assertions.

- **LK-D14 (2026-12-07, ERP Fase 7 Impor Excel & Cut-over)** — the controller
  invocation contract is now enforced with direction, and the Request
  property-access footgun is disarmed. Controllers are ALWAYS invoked with
  `($request)` only; route placeholders arrive via `$request->attribute()`.
  A two-argument controller (other frameworks' convention) used to die at
  HTTP as a raw `ArgumentCountError` while unit tests stayed green (they
  call the handler directly) — exactly the ERP Fase 7 trap. Now
  `Kernel::dispatch` reflects the method and fails with a `RuntimeException`
  naming the method, the offending parameters, the per-param fix
  (`$template → $request->attribute('template')`), the matched route, and
  HOW-TO §3c; defaulted/variadic parameters stay satisfied by the
  single-argument call. `Request::__get` keeps `$request->ip` working as a
  compat shim (exactly `ip()`; no deprecation emitted — this environment
  class prints deprecations into the body too) and turns every other unknown
  property into a `LogicException` naming the real methods — the ERP's
  "Undefined property" warning used to print INTO the response body under
  display_errors=On, shipping a corrupt "200" (mechanism verified by
  execution). `docs/HOW-TO.md` gains §3c "Controller & route params" (the
  contract, `attribute()`, the `{id:int}` narrowing+cast table, the verbatim
  guard message, the deliberately-not-proxy-aware `ip()`, the
  display_errors note). Suite: **684 tests / 2159 assertions green**
  (LkFeedbackD14Test, 7 tests).
