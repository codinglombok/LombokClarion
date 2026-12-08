# ADR-0007 — Feedback-ID traceability: every finding keeps a permanent ID

- Status: Accepted (since round 2)
- Provenance: the consumer feedback workflow that produced the entire v2.2.0 → v2.6.0 train

## Context

Consumer feedback arrives as documents ("project ERP feedback, phase N")
and becomes framework work spread across changelog sections, tests, and
release notes. Without stable identifiers, three things rot: cross-version
tracking ("was this fixed in r4 or r4.4?"), verification ("the consumer
re-tested X on their side"), and honesty ("we said we would close D10 and
didn't").

## Decision

Every finding gets a permanent ID at triage time and keeps it forever:

- `LK-Bnn` — bugs / defects (LK-B01 compiler mis-error, LK-B02 in-memory
  rate limiting, …)
- `LK-Dnn` — design/DX gaps (LK-D01 autoload shim, LK-D10 boot parity,
  LK-D13 template grammar, LK-D14 controller contract, …)
- `LK-Enn` — feature proposals (roadmap items, never silently dropped —
  see [`roadmap.md`](../roadmap.md))
- Audit-line findings keep their audit numbering (D-series, #nn) and their
  own trail in `docs/audits/`.

The ID appears in: the feedback document, the framework changelog section
that closes it, the locking test file that pins it
(`tests/LkFeedbackD11Test.php` …), and the consumer's verification notes.
Round narrative ("Round-N patch") describes WHEN; the ID is WHO.

## Consequences

- A finding's status is one grep away — no archaeology across zip builds.
- Closing a finding without a locking test is visible immediately.
- The feedback document itself is a versioned artifact
  ([`FEEDBACK-LOMBOKCLARION.md`](../FEEDBACK-LOMBOKCLARION.md)) updated per
  consumer phase — IDs stay stable even as verification notes accumulate.

## Non-goals

IDs are not issue numbers (there is no issue tracker dependency here) and
not public API. They are traceability anchors for humans.
