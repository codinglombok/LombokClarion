<?php

declare(strict_types=1);

/**
 * Case-collision guard (finding D2.1).
 *
 * On case-INSENSITIVE filesystems (Windows NTFS, macOS APFS default) two
 * tracked paths that differ only by case are ONE file: `git pull` then fails
 * with "untracked working tree files would be overwritten" (a message that
 * never mentions case), Explorer shows one entry, and `git add -A` merges
 * them silently. The D2 incident was exactly this: CHANGELOG.md + changelog.md
 * in one repo.
 *
 * Compares the LOWERCASED paths of everything git tracks and exits 1 on the
 * first collision, naming both paths. CI runs it on every push (see
 * .github/workflows/ci.yml) so the collision can never be merged.
 *
 * Usage: php bin/check-case-collisions.php   (from the repo root)
 */

$listed = shell_exec('git ls-files 2>&1');

if ($listed === null || $listed === false || trim($listed) === '') {
    fwrite(STDERR, "check-case-collisions: `git ls-files` returned nothing — run from a git working tree.\n");
    exit(2);
}

$seen = [];

foreach (explode("\n", rtrim($listed)) as $path) {
    $path = trim($path);

    if ($path === '') {
        continue;
    }

    $lower = strtolower($path);

    if (isset($seen[$lower])) {
        fwrite(STDERR, sprintf(
            "CASE COLLISION: \"%s\" and \"%s\" differ only by case — fatal on Windows/macOS checkouts (finding D2.1).\n",
            $seen[$lower],
            $path
        ));
        exit(1);
    }

    $seen[$lower] = $path;
}

echo "check-case-collisions: no case-only path collisions (" . count($seen) . " tracked files).\n";
exit(0);
