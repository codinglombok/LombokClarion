# ADR-0008 — Dev/compiled boot parity is enforced by a probe, not trusted

- Status: Accepted (v2.2.0 — LK-D10)
- Provenance: consumer finding LK-D10 — 500s that appeared ONLY after `optimize`, in production, on classes that worked in dev

## Context

The dev container autowires concrete classes; the compiled container only
knows what it compiled. The gap is invisible in every test that boots in
dev mode and catastrophic only in production (a `CommandBus` handler
registered on the bus dispatches fine in dev and throws
`NotFoundException` after `optimize`). Error messages that merely say "add
an explicit binding" make the developer guess WHICH of three actions is
the right one.

## Decision

Parity is a tested property with three enforcement layers:

1. Bus handler registrations (`CommandBus::handlers()` /
   `QueryBus::handlers()`, read-only maps) are collected by `optimize` and
   added to the compile roots automatically (`[root]` lines; an unreachable
   bus is a `[skip]` with the manual fix — never a hard failure).
2. Compiled-boot `NotFoundException` for an EXISTING concrete class names
   the three real fixes (bus / `extraRootIds` / explicit bind) instead of
   interface-shaped advice.
3. A parity probe in `optimize` resolves every candidate id (bindings +
   roots + bus handlers) from BOTH containers and reports `[parity]`
   mismatches. Externally-provided ids (PDO, ConnectionManager) are
   installed into the probe container exactly as request boot does — no
   false positives on live-handle dependencies. Report-only (exit 0);
   `--no-parity-probe` opts out.

## Consequences

- The LK-D10 pattern became the consumer's standard flow: new handlers
  only need the bus registration; `optimize` prints them as `[root]` and
  the parity count is part of every phase DoD (verified repeatedly at 32,
  63, 75, 95, 104, 113, 118, and 122 ids / 0 mismatches).
- Dev boot may autowire; compiled boot may not — and the DIFFERENCE is now
  reported, never silent.
- The probe is deliberately report-only: a deploy tool must not fail
  because of an id an application intentionally resolves lazily.

## Related

[ADR-0001](0001-explicit-over-magic.md) (why compiled boot can only see
explicit wiring) · `docs/HOW-TO.md` §"optimize" ·
[`tech-debt.md`](../tech-debt.md) TD-PARITY-1.
