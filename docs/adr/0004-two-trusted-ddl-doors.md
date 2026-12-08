# ADR-0004 — Two trusted DDL doors: `execTrustedDdl()` and `statement()`

- Status: Accepted (v2.2.0 — LK-B04; extended v2.5.0 — LK-D12)
- Provenance: consumer findings LK-B04 and LK-D12; the doors' sibling is View\Safe::mark()

## Context

Bound-params-only is the QueryBuilder's iron rule (§7: every VALUE is a
bound parameter). But SQL has surfaces where binding is impossible:

1. **DDL** — identifiers and type fragments (`CREATE TABLE "t" (...)`,
   `REVOKE UPDATE, DELETE ON audit_log FROM PUBLIC`, triggers, views,
   partial indexes). Values NEVER belong here.
2. **Data migration DML** — backfills (`INSERT INTO new SELECT …`),
   normalizations, enum-table conversions. Values belong here, as
   placeholders, and refusing the whole category pushed every application
   to invent its own un-audited hatch.

Without a sanctioned path for (1), one schema decision (the REVOKE) ended
up in a separate deploy script; without one for (2), enterprise data
migrations were impossible inside the framework at all.

## Decision

Two deliberately narrow doors on `SchemaBuilder`, each with teeth:

- `execTrustedDdl(string $sql)` — DDL only. Gated by `TrustedDdl::mark()`,
  which verifies the statement STARTS with a DDL verb (CREATE, ALTER, DROP,
  TRUNCATE, RENAME, COMMENT, GRANT, REVOKE) and returns the SQL unchanged.
  You cannot launder a SELECT through it. One schema decision stays in ONE
  place: the migration that created the table.
- `statement(string $sql, array $bindings = []): int` (v2.5.0) — DML with
  MANDATORY placeholders, zero interpolation by contract. The DML sibling
  of the DDL door. `TrustedDdl::mark()`'s rejection message points here.

`MigrateCommand`/`SeedCommand` carry the LK-B03 `factories` map, so a
migration with dependencies (PDO, hasher, clock) is constructed explicitly
via array-callable factories — the wiring discipline of
[ADR-0001](0001-explicit-over-magic.md) survives into migrations.

## Consequences

- Migration code that uses either door is greppable and auditable; the
  doors' names are the review vocabulary.
- The rule "values are bound, always" now has exactly two documented
  exceptions, each mechanically narrow.
- Consumer migration style converged on pure-DDL migrations
  (triggers/REVOKE via door 1) with `statement()` reserved for genuine
  backfills — the framework documents both patterns in `docs/HOW-TO.md`.
