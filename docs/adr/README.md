# Decision records (ADR)

> Architecture Decision Records for LombokClarion. One file per decision,
> immutable once accepted (a new ADR supersedes, it never edits); each names
> the provenance (audit finding / feedback ID) and the release that carries
> the implementation. Index:

| ADR | Decision | Status | Carried by |
|---|---|---|---|
| [0001](0001-explicit-over-magic.md) | Explicit over magic — no auto-discovery, manifest-file wiring | Accepted | since 1.0.0 |
| [0002](0002-refuse-to-downgrade-argon2id.md) | Password hashing refuses to downgrade (Argon2id or die) | Accepted | since 1.0.0; doctor exactness v2.2.0 |
| [0003](0003-db-backed-rate-limit-default.md) | DB-backed rate limiting is the default outside long-running runtimes | Accepted | v2.2.0 (LK-B02) |
| [0004](0004-two-trusted-ddl-doors.md) | Two trusted DDL doors: `execTrustedDdl()` (DDL) and `statement()` (DML, placeholders mandatory) | Accepted | v2.2.0 / v2.5.0 (LK-B04, LK-D12) |
| [0005](0005-lockstep-semver-monorepo.md) | Lockstep SemVer monorepo; tags are the release mechanism; never move a published tag | Accepted | canonical policy |
| [0006](0006-docs-only-releases.md) | Docs-only patch releases are legitimate releases | Accepted | v2.5.1 precedent |
| [0007](0007-feedback-id-traceability.md) | Every consumer finding keeps a permanent ID (LK-…) traced to changelog + locking tests | Accepted | since round 2 |
| [0008](0008-compiled-boot-parity-enforced.md) | Dev/compiled boot parity is enforced by a probe, not trusted | Accepted | v2.2.0 (LK-D10) |

Related: the superseded-by-repo-policy internal release-management notes live
OUTSIDE the repo (see [`RELEASE-PLAYBOOK.md`](../RELEASE-PLAYBOOK.md) and
[`PUBLISHING.md`](../PUBLISHING.md) for the public halves).
