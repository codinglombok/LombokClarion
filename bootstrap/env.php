<?php

declare(strict_types=1);

/**
 * Minimal .env loader — the piece that makes `cp .env.example .env` actually
 * work. Before this file existed, every config value was read straight from
 * getenv(): a copied .env was silently IGNORED, so a fresh clone on any OS
 * (most visibly Windows/Laragon, where inline env vars are awkward) hit the
 * #44 production guard's 500 with no way to fix it from the documented
 * .env.example. The docblock claimed "Either keep this .env, or inline them"
 * — true only for the half of the workflow that never loaded the file.
 *
 * SEMANTICS (deliberately boring, dotenv-conventional):
 *  - The REAL environment always wins. A key already present via putenv()
 *    or the process environment is never overwritten. This is what keeps
 *    the test harness contract (putenv('APP_ENV=testing') BEFORE autoload)
 *    authoritative, and it is the 12-factor expectation: file = defaults
 *    for local boot, process = deployment truth.
 *  - Only the project-root .env is read, exactly once, here in autoload.php
 *    — before any config, service, or command runs. No other code re-reads it.
 *  - Supported lines: `KEY=VALUE`, `export KEY=VALUE`, blank lines, `#`
 *    comments (leading or trailing, unquoted values only), optional single
 *    or double quotes (double strips \" and \\ escapes). A UTF-8 BOM on the
 *    first line is tolerated — Windows editors add one.
 *  - No variable interpolation, no multiline values, no ${...} expansion.
 *    Anything fancier belongs in the deployment secret manager, not here.
 *  - Invalid keys are skipped silently: a malformed line must not decide
 *    whether the app boots.
 *
 * SECURITY: .env lives in the project ROOT, outside public/ — the built-in
 * server and every sane webserver config only expose public/ as the docroot,
 * so the file is not reachable by URL. .gitignore already excludes it
 * (".env.example is committed, .env is not").
 */
return static function (string $path): void {
    if (!is_file($path) || !is_readable($path)) {
        return; // No .env is a normal state (deployment via real env vars).
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        // Strip a UTF-8 BOM if a Windows editor added one to the first line.
        $line = ltrim($line, "\xEF\xBB\xBF \t");

        if ($line === '' || $line[0] === '#') {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = substr($line, strlen('export '));
        }

        $equals = strpos($line, '=');
        if ($equals === false) {
            continue;
        }

        $key = trim(substr($line, 0, $equals));
        if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $key)) {
            continue;
        }

        $value = trim(substr($line, $equals + 1));
        $length = strlen($value);

        if ($length >= 2 && (($value[0] === '"' && $value[$length - 1] === '"')
            || ($value[0] === "'" && $value[$length - 1] === "'"))) {
            $quoted = $value[0];
            $value = substr($value, 1, -1);
            if ($quoted === '"') {
                $value = str_replace(['\\"', '\\\\'], ['"', '\\'], $value);
            }
        } else {
            // Unquoted: a trailing " # comment" is not part of the value.
            $comment = strpos($value, ' #');
            if ($comment !== false) {
                $value = rtrim(substr($value, 0, $comment));
            }
        }

        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
};
