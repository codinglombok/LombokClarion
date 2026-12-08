# ADR-0005 — Lockstep SemVer monorepo; tags are the release mechanism

- Status: Accepted (canonical versioning policy)
- Provenance: docs/PUBLISHING.md (public) + the release-management SOP (operational); the online registry state it aligns with

## Context

Thirty `lombokclarion/*` packages live in one monorepo and are split to
read-only mirrors (`codinglombok/<pkg>`) that Packagist watches. Two
versioning models are possible: per-package versions (flexible, but
thirty release procedures and thirty drift surfaces) or one shared version
(atomic releases, one procedure). Registry history adds constraints:
Packagist's published line was at 2.x with a live `2.2.x-dev` channel —
any release below 2.2.0 would move the public line BACKWARD, and `v2.1.0`
once shipped pointing at the same commit as `v2.0.0`.

## Decision

1. All packages share the monorepo's tag version (lockstep). Package
   `composer.json` files carry NO `version` field — the tag is the version.
2. **Tags are the release mechanism.** `split.yml` mirrors each tag to all
   thirty package repos; Packagist picks versions up from the mirrors.
   The repo is never deleted and re-uploaded: the registry line continues
   in place, and history is provenance (license notices, audits).
3. Alignment rule: the next tag MUST be greater than the published line.
   A bundle-only naming (e.g. a "devkit" zip) must never become a git tag.
4. **A new version number is only ever cut on a NEW commit** (the v2.1.0
   same-commit incident is the precedent this rule exists for).
5. Patch = bugfix only; minor = new features; major = breaking (last
   resort — prefer deprecate-then-remove). Pre-releases: `vX.Y.Z-beta.N`.
6. Never delete or force-move a published tag (Packagist caches hashes);
   a bad release is fixed by a NEW patch tag.
7. Changelog discipline: the release section is finalized (renamed from
   "Unreleased") in the same commit that gets tagged; release notes are
   cut from that section.

## Consequences

- One release procedure for the whole stack (see
  [`RELEASE-PLAYBOOK.md`](../RELEASE-PLAYBOOK.md)); CI green + changelog
  finalized are the gate conditions.
- Consumers pin `lombokclarion/framework:^2.x` and receive atomic stacks.
- Local build names (r4.6-style zips) are delivery vehicles for offline
  work, NOT versions; their mapping to tags is recorded in
  [`FRAMEWORK-CHANGELOG.md`](../FRAMEWORK-CHANGELOG.md) release-train map.
