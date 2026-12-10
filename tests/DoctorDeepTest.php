<?php

declare(strict_types=1);

/**
 * Findings D9 / D13 / D7 — `doctor --deep`, asset staleness, and the
 * driver-aware database probes.
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use LombokClarion\Console\BuiltIn\DoctorCommand;

function deep_root(): string
{
    $dir = sys_get_temp_dir() . '/lc-deep-' . bin2hex(random_bytes(6));
    mkdir($dir . '/storage/logs', 0777, true);
    mkdir($dir . '/resources', 0777, true);

    return $dir;
}

function deep_streams(): array
{
    return [fopen('php://memory', 'w+b'), fopen('php://memory', 'w+b')];
}

function deep_read($stream): string
{
    rewind($stream);
    $content = stream_get_contents($stream);
    fclose($stream);

    return $content === false ? '' : $content;
}

/** @return array<string, string|null> */
function deep_env(Closure $fn, array $values = []): mixed
{
    $original = [];

    foreach (array_merge(['DB_DRIVER' => null, 'DB_DATABASE' => null, 'DB_HOST' => null, 'DB_PORT' => null], $values) as $key => $value) {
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
        foreach ($original as $key => $old) {
            if ($old === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $old);
            }
        }
    }
}

test('D9: doctor --deep FAILS on a stale compiled route index and names `optimize`', function () {
    $root = deep_root();
    file_put_contents($root . '/.env', "APP_ENV=local\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\n");
    touch($root . '/storage/database.sqlite');
    file_put_contents($root . '/storage/routes.compiled.php', "<?php return ['fingerprint' => 'stale-fingerprint'];\n");

    [$out, $err] = deep_streams();

    $exit = deep_env(fn (): int => (new DoctorCommand(
        $root,
        $out,
        $err,
        routeFingerprint: static fn (): string => 'live-fingerprint',
    ))->run(['--deep']));

    $output = deep_read($out);
    assertSame(1, $exit, 'a stale route index 500s EVERY request under compiled boot: ' . $output);
    assertStringContainsString('[FAIL]', $output);
    assertStringContainsString('route fingerprint', $output);
    assertStringContainsString('optimize', $output);
});

test('D9: doctor --deep passes when the fingerprint matches', function () {
    $root = deep_root();
    file_put_contents($root . '/.env', "APP_ENV=local\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\n");
    touch($root . '/storage/database.sqlite');
    file_put_contents($root . '/storage/routes.compiled.php', "<?php return ['fingerprint' => 'same'];\n");

    [$out, $err] = deep_streams();

    $exit = deep_env(fn (): int => (new DoctorCommand(
        $root,
        $out,
        $err,
        routeFingerprint: static fn (): string => 'same',
    ))->run(['--deep']));

    $output = deep_read($out);
    assertSame(0, $exit, $output);
    assertStringContainsString('route fingerprint: storage/routes.compiled.php matches', $output);
});

test('D9/D13: doctor --deep WARNS (not fails) when assets are stale', function () {
    $root = deep_root();
    file_put_contents($root . '/.env', "APP_ENV=local\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\n");
    touch($root . '/storage/database.sqlite');
    touch($root . '/storage/assets.manifest.php');

    sleep(1); // mtime granularity: the source must be strictly NEWER
    file_put_contents($root . '/resources/lombok.css', '.x{}');

    [$out, $err] = deep_streams();

    $exit = deep_env(fn (): int => (new DoctorCommand(
        $root,
        $out,
        $err,
        routeFingerprint: null,
        assetSourceDirs: [$root . '/resources'],
    ))->run(['--deep']));

    $output = deep_read($out);
    assertSame(0, $exit, 'stale assets are advisory, not fatal: ' . $output);
    assertStringContainsString('[WARN]', $output);
    assertStringContainsString('asset manifest is STALE', $output);
    assertStringContainsString('optimize', $output);
});

test('D7: doctor probes a DEAD server into a FAIL with the two distinct fixes — and survives', function () {
    $root = deep_root();
    file_put_contents($root . '/.env', "APP_ENV=local\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\n");

    [$out, $err] = deep_streams();

    $exit = deep_env(fn (): int => (new DoctorCommand($root, $out, $err))->run([]), [
        'DB_DRIVER' => 'mysql',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '1',
        'DB_DATABASE' => 'my_app',
        'DB_USERNAME' => 'root',
        'DB_PASSWORD' => '',
    ]);

    $output = deep_read($out);
    assertSame(1, $exit, 'a dead server must fail doctor, loudly: ' . $output);
    assertStringContainsString('database server not reachable', $output);
    assertStringContainsString('Start All', $output);
    assertStringContainsString('pdo_mysql (required by DB_DRIVER=mysql)', $output);
});

test('D7: doctor no longer prints a fix hint after a PASSING extension check (D18.4)', function () {
    $root = deep_root();
    file_put_contents($root . '/.env', "APP_ENV=local\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\n");
    touch($root . '/storage/database.sqlite');

    [$out, $err] = deep_streams();

    $exit = deep_env(fn (): int => (new DoctorCommand($root, $out, $err))->run([]));

    $output = deep_read($out);
    assertSame(0, $exit, $output);
    assertStringNotContainsString("[OK]   extension openssl\n       -> Enable it in php.ini", $output);
});
