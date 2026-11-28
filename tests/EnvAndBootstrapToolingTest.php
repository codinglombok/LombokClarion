<?php

declare(strict_types=1);

/**
 * Tests for the fresh-clone bootstrap path:
 *
 *  - bootstrap/env.php: the .env loader (the file that makes
 *    `cp .env.example .env` actually mean something — before it existed the
 *    copied file was silently ignored and a fresh clone 500'd behind the
 *    #44 guard on every OS, most painfully on Windows where inline env vars
 *    are awkward).
 *  - key:generate: the Windows-safe APP_KEY bootstrap (openssl is not on a
 *    default Windows PATH).
 *  - doctor: the first responder for a 500 whose actionable message lives
 *    only in storage/logs.
 *
 * Every test that touches the process environment saves and restores the
 * keys it changed (same contract as ErrorPageTest) — the suite runs in one
 * process and the harness itself relies on APP_ENV=testing.
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use LombokClarion\Console\BuiltIn\DoctorCommand;
use LombokClarion\Console\BuiltIn\KeyGenerateCommand;

/** Unique temp dir with an isolated project root shape (storage/ etc.). */
function envtool_root(): string
{
    $dir = sys_get_temp_dir() . '/lc-envtool-' . bin2hex(random_bytes(6));
    mkdir($dir . '/storage/logs', 0777, true);

    return $dir;
}

/** In-memory capture streams so asserts read exactly what the CLI wrote. */
function envtool_streams(): array
{
    return [fopen('php://memory', 'w+b'), fopen('php://memory', 'w+b')];
}

function envtool_read($stream): string
{
    rewind($stream);
    $content = stream_get_contents($stream);
    fclose($stream);

    return $content === false ? '' : $content;
}

/**
 * Run a closure under a temporary set of environment values, restoring the
 * previous state (set OR unset) afterwards — putenv('KEY') with no '=' unsets.
 *
 * @param array<string, string|null> $values null = ensure the key is ABSENT
 */
function envtool_with_env(array $values, Closure $fn): mixed
{
    $original = [];

    foreach ($values as $key => $value) {
        $original[$key] = getenv($key);

        if ($value === null) {
            putenv($key);
        } else {
            putenv($key . '=' . $value);
        }
    }

    try {
        return $fn();
    } finally {
        foreach ($original as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
    }
}

// ── bootstrap/env.php — the loader ──────────────────────────────────────────

test('the .env loader loads KEY=VALUE pairs into getenv when the env is empty', function () {
    envtool_with_env(['LC_TEST_BASIC' => null], function (): void {
        $path = envtool_root() . '/.env';
        file_put_contents($path, "LC_TEST_BASIC=hello\n");

        (require __DIR__ . '/../bootstrap/env.php')($path);

        assertSame('hello', getenv('LC_TEST_BASIC'), 'a plain KEY=VALUE line must reach getenv()');
        assertSame('hello', $_ENV['LC_TEST_BASIC'] ?? null, '$_ENV must mirror the parsed value');
    });
});

test('the .env loader never overwrites the real environment', function () {
    envtool_with_env(['LC_TEST_PRECEDENCE' => 'process-wins'], function (): void {
        $path = envtool_root() . '/.env';
        file_put_contents($path, "LC_TEST_PRECEDENCE=file-loses\n");

        (require __DIR__ . '/../bootstrap/env.php')($path);

        assertSame('process-wins', getenv('LC_TEST_PRECEDENCE'),
            'the process environment must win over the file — this is what keeps the '
            . "harness contract (putenv('APP_ENV=testing') before autoload) authoritative");
    });
});

test('the .env loader handles quotes, comments, export prefix and BOM', function () {
    envtool_with_env(['LC_TEST_QUOTED' => null, 'LC_TEST_EXPORTED' => null, 'LC_TEST_HASH' => null], function (): void {
        $path = envtool_root() . '/.env';

        file_put_contents($path, "\xEF\xBB\xBF# leading comment\n"
            . "export LC_TEST_EXPORTED=exported\n"
            . "\n"
            . "LC_TEST_QUOTED=\"a quoted value\"\n"
            . "LC_TEST_HASH=tail # trailing comment\n"
            . "this line has no equals sign and must be skipped\n");

        (require __DIR__ . '/../bootstrap/env.php')($path);

        assertSame('a quoted value', getenv('LC_TEST_QUOTED'));
        assertSame('exported', getenv('LC_TEST_EXPORTED'));
        assertSame('tail', getenv('LC_TEST_HASH'), 'a trailing comment must not become part of the value');
    });
});

test('a missing .env file is a normal state, not an error', function () {
    // Must not throw and must not touch the environment.
    (require __DIR__ . '/../bootstrap/env.php')(
        envtool_root() . '/does-not-exist.env'
    );

    assertTrue(true); // survived the call
});

// ── key:generate ────────────────────────────────────────────────────────────

test('key:generate creates a bootable .env (APP_ENV=local + 64-hex key) in one command', function () {
    $root = envtool_root();
    [$out, $err] = envtool_streams();

    $exit = (new KeyGenerateCommand($root . '/.env', $out, $err))->run([]);

    assertSame(0, $exit, 'a fresh clone must bootstrap with a single key:generate');
    assertTrue(is_file($root . '/.env'), 'the .env file was not created');

    $lines = file($root . '/.env', FILE_IGNORE_NEW_LINES) ?: [];
    $key = null;
    $env = null;
    foreach ($lines as $line) {
        if (str_starts_with($line, 'APP_KEY=')) {
            $key = substr($line, strlen('APP_KEY='));
        }
        if (str_starts_with($line, 'APP_ENV=')) {
            $env = substr($line, strlen('APP_ENV='));
        }
    }

    assertNotNull($key, 'APP_KEY missing from the created .env');
    assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key, 'the key must be 64 hex chars (32 random bytes)');

    assertNotNull($env, 'APP_ENV missing from the created .env');
    assertSame('local', $env, 'a created .env must boot in a local context — that is the point of the command');

    // The secret must not leak into default output (scrollback outlives sessions).
    assertStringNotContainsString($key, envtool_read($out), 'the key must not be echoed by default');
});

test('key:generate refuses to overwrite an existing APP_KEY without --force', function () {
    $root = envtool_root();
    [$out, $err] = envtool_streams();

    (new KeyGenerateCommand($root . '/.env', $out, $err))->run([]);

    $before = file_get_contents($root . '/.env');
    [$out2, $err2] = envtool_streams();

    $exit = (new KeyGenerateCommand($root . '/.env', $out2, $err2))->run([]);

    assertSame(1, $exit, 'overwriting a key without --force must fail loudly');
    assertSame($before, file_get_contents($root . '/.env'), 'the file must be untouched on refusal');
    assertStringContainsString('--force', envtool_read($err2), 'the refusal must name the deliberate path forward');
});

test('key:generate --force rotates the key and warns what breaks', function () {
    $root = envtool_root();
    [$out, $err] = envtool_streams();

    (new KeyGenerateCommand($root . '/.env', $out, $err))->run([]);
    $first = null;
    preg_match('/^APP_KEY=([0-9a-f]{64})$/m', (string) file_get_contents($root . '/.env'), $m);
    $first = $m[1] ?? null;

    [$out2, $err2] = envtool_streams();
    $exit = (new KeyGenerateCommand($root . '/.env', $out2, $err2))->run(['--force']);

    assertSame(0, $exit);
    preg_match('/^APP_KEY=([0-9a-f]{64})$/m', (string) file_get_contents($root . '/.env'), $m2);
    $second = $m2[1] ?? null;

    assertNotNull($first);
    assertNotNull($second);
    assertNotSame($first, $second, '--force must actually rotate the key');
    assertStringContainsString('invalidates', envtool_read($err2),
        'rotation must warn that old HMACs stop verifying');
});

test('key:generate --show prints the key and writes nothing', function () {
    $root = envtool_root();
    [$out, $err] = envtool_streams();

    $exit = (new KeyGenerateCommand($root . '/.env', $out, $err))->run(['--show']);

    assertSame(0, $exit);
    assertTrue(!is_file($root . '/.env'), '--show must not create a file');
    assertMatchesRegularExpression('/^[0-9a-f]{64}\s*$/', envtool_read($out),
        '--show exists for pipelining into a real env var — it must print ONLY the key');
});

test('key:generate preserves an existing APP_ENV instead of forcing local', function () {
    $root = envtool_root();
    file_put_contents($root . '/.env', "APP_ENV=production\nAPP_KEY=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef\n");
    [$out, $err] = envtool_streams();

    $exit = (new KeyGenerateCommand($root . '/.env', $out, $err))->run(['--force']);

    assertSame(0, $exit);
    $env = (string) file_get_contents($root . '/.env');
    assertStringContainsString('APP_ENV=production', $env,
        'an author-written APP_ENV is deployment truth — key:generate must not touch it');
});

// ── doctor ──────────────────────────────────────────────────────────────────

test('doctor passes (exit 0) on a coherent local environment', function () {
    $root = envtool_root();
    file_put_contents($root . '/.env', "APP_ENV=local\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\n");
    touch($root . '/storage/database.sqlite');
    foreach (['services', 'config', 'routes'] as $name) {
        touch($root . '/storage/' . $name . '.compiled.php');
    }

    [$out, $err] = envtool_streams();

    $exit = envtool_with_env([
        'APP_ENV' => 'local',
        'APP_KEY' => bin2hex(random_bytes(32)),
    ], fn (): int => (new DoctorCommand($root, $out, $err))->run([]));

    $output = envtool_read($out);
    assertSame(0, $exit, 'a coherent local setup must pass doctor: ' . $output);
    assertStringContainsString('all checks passed', $output);
    assertStringNotContainsString('[FAIL]', $output);
});

test('doctor fails with the exact fix when APP_KEY is missing and APP_ENV unset', function () {
    $root = envtool_root();
    [$out, $err] = envtool_streams();

    $exit = envtool_with_env([
        'APP_ENV' => null,
        'APP_KEY' => null,
    ], fn (): int => (new DoctorCommand($root, $out, $err))->run([]));

    $output = envtool_read($out);
    $stderr = envtool_read($err);
    assertSame(1, $exit, 'unset APP_ENV counts as production (fail-safe) — doctor must mirror the guard');
    assertStringContainsString('APP_KEY missing, repo-default, or shorter than 32 chars', $output);
    assertStringContainsString('key:generate', $output, 'the failure must name its fix');
    assertStringContainsString('FAILED', $stderr);
});

test('doctor warns (not fails) on a placeholder key in a local environment', function () {
    $root = envtool_root();
    // Everything ELSE coherent: .env, DB file, compiled artifacts — so the
    // ONLY finding is the placeholder key.
    file_put_contents($root . '/.env', "APP_ENV=local\n");
    touch($root . '/storage/database.sqlite');
    foreach (['services', 'config', 'routes'] as $name) {
        touch($root . '/storage/' . $name . '.compiled.php');
    }

    [$out, $err] = envtool_streams();

    $exit = envtool_with_env([
        'APP_ENV' => 'local',
        'APP_KEY' => 'change-me-to-a-random-32-byte-secret',
    ], fn (): int => (new DoctorCommand($root, $out, $err))->run([]));

    $output = envtool_read($out);
    assertSame(0, $exit, 'a placeholder key boots locally — the suite must stay green: ' . $output);
    assertStringContainsString('deploy will refuse it', $output);
    assertStringContainsString('key:generate', $output);
    assertStringNotContainsString('[FAIL]', $output);
});

test('doctor reports a missing database file and names migrate as the fix', function () {
    $root = envtool_root();
    [$out, $err] = envtool_streams();

    $exit = envtool_with_env([
        'APP_ENV' => 'local',
        'APP_KEY' => bin2hex(random_bytes(32)),
        'DB_DRIVER' => 'sqlite',
    ], fn (): int => (new DoctorCommand($root, $out, $err))->run([]));

    $output = envtool_read($out);
    assertSame(1, $exit, 'no DB file on sqlite = the app cannot serve pages — a real FAIL');
    assertStringContainsString('database file exists', $output);
    assertStringContainsString('migrate', $output);
});

test('doctor never prints the APP_KEY value', function () {
    $root = envtool_root();
    file_put_contents($root . '/.env', "APP_ENV=local\n");
    [$out, $err] = envtool_streams();

    $secret = bin2hex(random_bytes(32));

    envtool_with_env([
        'APP_ENV' => 'local',
        'APP_KEY' => $secret,
    ], fn (): int => (new DoctorCommand($root, $out, $err))->run([]));

    $output = envtool_read($out);
    assertStringNotContainsString($secret, $output,
        'doctor output lands in terminal scrollback and CI logs — the key value must never be printed');
});
