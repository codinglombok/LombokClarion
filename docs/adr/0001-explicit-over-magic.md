# ADR-0001 — Explicit over magic: no auto-discovery, manifest-file wiring

- Status: Accepted (since 1.0.0)
- Provenance: the framework's founding design requirement (§2.1–2.6); re-validated by every consumer port since

## Context

PHP frameworks accelerate the first hour by discovering things on your
behalf: config files, service providers, route attributes, commands,
migrations. The cost arrives later — a security audit has to re-derive what
the application actually wires, and two consumers of the same framework can
behave differently for reasons that live outside their own repos.

## Decision

There is no auto-discovery anywhere in LombokClarion. Every binding, route,
command, migration, and seeder is registered in an explicit manifest file
(`bootstrap/*.php`): seven small bootstrap files are the whole wiring of an
application, readable and auditable top to bottom in minutes. "Magic"
features (Facades, ActiveRecord, laravel-flavor) exist as opt-in packages
that are never loaded by default and are structurally forbidden from
`app/Domain/**` (enforced by `bin/check-domain-boundary.php`).

## Consequences

- First-hour convenience is traded away on purpose; `docs/HOW-TO.md` and
  the generator commands (`make:*`) exist to make the explicit path the
  easy path.
- Security review of an application reduces to reading its manifests —
  proven across every feedback round: each phase review could ground its
  findings in `routes.php` + `config/*` alone.
- Compiled boot (`optimize`) stays possible at all: an AOT compiler can
  only compile what it can SEE, and explicit wiring is seeable.

## Non-decisions

This ADR does not ban reflection; it bans INVISIBLE wiring. Reflection
inside the container (autowiring concrete classes in dev boot) is fine —
dev/compiled parity for it is governed by [ADR-0008](0008-compiled-boot-parity-enforced.md).
