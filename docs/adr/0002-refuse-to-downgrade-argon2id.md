# ADR-0002 — Password hashing refuses to downgrade (Argon2id or die)

- Status: Accepted (since 1.0.0; doctor exactness closed in v2.2.0 / LK-B05)
- Provenance: security requirement §6; consumer finding LK-B05; consumer praise §3 of the feedback record

## Context

A PHP build can exist without libargon2 while still having ext-sodium.
Under such a build, the tempting fallback chain is: "Argon2id unavailable →
use bcrypt → warn in logs". Every link in that chain is a silent
downgrade of a security property the application believes it has.

## Decision

The framework refuses to downgrade. `Argon2idPasswordHasher` is the only
default hasher; on a build without `PASSWORD_ARGON2ID` it throws with a
message naming the fix. `doctor` (since LK-B05) checks
`defined('PASSWORD_ARGON2ID')` EXACTLY — `extension_loaded('sodium')` alone
is not accepted — and fails the check with the download/build hint, so the
gap is caught BEFORE `migrate`/`seed` have half-run the pipeline.

## Consequences

- A deploy with a wrong PHP build dies loudly at `doctor` (or at first
  hashing), never silently at the fifth login.
- Consumer verification treats `doctor: all checks passed` including the
  Argon2id line as a release gate (it is one in the CI windows job).
- No configuration surface selects a "weaker but portable" mode; an
  application that truly needs another algorithm implements its own hasher
  explicitly and owns that decision.

## Anti-pattern this replaces

`password_hash($pw, PASSWORD_DEFAULT)` — whatever the build happens to
have — is an environment-dependent security policy. This framework's policy
is environment-independent: Argon2id, or no boot.
