# ADR-0006 — Docs-only patch releases are legitimate releases

- Status: Accepted (v2.5.1 precedent)
- Provenance: round 7 / LK-D13 — the template grammar was undocumented; two daily-use syntax facts (`@php` unsupported, concat is `.`) were discoverable only by reading compiler docblocks

## Context

Feedback rounds surface two classes of gaps: code defects (LK-B*) and
"the contract exists but is invisible" gaps (LK-D13's template grammar,
LK-D14's controller invocation contract). Defects ship in feature/patch
releases; the second class often carries NO code change — only
documentation — yet it deserves the same release discipline, because
consumers upgrade, audit, and pin against releases, not against wikis.

## Decision

A docs-only change is a legitimate patch release. The v2.5.1 precedent:
LK-D13 shipped as `docs/HOW-TO.md` §3b "Template syntax — grammar view"
with zero framework code changed and an explicit suite statement
("stays 677 tests / 2129 assertions — nothing moved"). The discipline:

1. Docs-only does not mean effort-free: the round's method — every
   documented scenario is EXECUTED before it is written (13 template
   scenarios for §3b) — is the standard for any "grammar" documentation.
2. The changelog entry states docs-only explicitly (so consumers know no
   binaries/behavior moved).
3. The suite statement is still mandatory — proving "nothing moved" is
   part of the release, not an assumption.

## Consequences

- Consumer-reported "documented contract" findings can be closed within a
  patch cycle without waiting for a feature release.
- The release train's SemVer discipline stays intact: docs-only = patch
  level (v2.5.1), never smuggled into a feature tag.
- When a docs finding ALSO has a small code fix (LK-D14's reflection guard
  + Request shim), the fix and the docs ship together as a minor
  (v2.6.0) — docs-only applies only when the answer really is only words.
