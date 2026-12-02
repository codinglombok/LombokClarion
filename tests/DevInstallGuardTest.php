<?php

declare(strict_types=1);

/**
 * Finding D3.1 — the dev-only sub-directory install guard.
 *
 * A sub-directory install (http://localhost/erp/login) can NEVER work:
 * routes match the full REQUEST_URI and asset URLs render absolute. The
 * guard turns that from a stream of confusing 404s into one actionable
 * message. Pinned per installation shape, per env, per SAPI.
 */

use LombokClarion\Http\DevInstallGuard;

test('D3.1: docroot = public/ (SCRIPT_NAME /index.php) is fine', function () {
    assertSame(null, DevInstallGuard::violation([
        'SCRIPT_NAME' => '/index.php',
        'REQUEST_URI' => '/login',
    ], 'local'));
});

test('D3.1: Laragon root shim (/public/index.php) is fine', function () {
    assertSame(null, DevInstallGuard::violation([
        'SCRIPT_NAME' => '/public/index.php',
        'REQUEST_URI' => '/login',
    ], 'local'));
});

test('D3.1: a sub-directory install is detected and the message names the fixes', function () {
    $message = DevInstallGuard::violation([
        'SCRIPT_NAME' => '/erp-app-lc/public/index.php',
        'REQUEST_URI' => '/erp-app-lc/login',
    ], 'local');

    assertTrue(is_string($message));
    assertStringContainsString('Sub-directory install detected', $message);
    assertStringContainsString('/erp-app-lc', $message);
    assertStringContainsString('<folder>.test', $message);
    assertStringContainsString('lombokclarion serve', $message);
    assertStringContainsString('docs/DEPLOYMENT.md', $message);
});

test('D3.1: Windows backslash SCRIPT_NAME is normalised', function () {
    assertSame(null, DevInstallGuard::violation([
        'SCRIPT_NAME' => '\\public\\index.php',
        'REQUEST_URI' => '/login',
    ], 'local'));
});

test('D3.1: production and unset APP_ENV are NOT judged (operator owns the topology)', function () {
    $server = ['SCRIPT_NAME' => '/erp/public/index.php', 'REQUEST_URI' => '/erp/login'];

    assertSame(null, DevInstallGuard::violation($server, 'production'));
    assertSame(null, DevInstallGuard::violation($server, false));
    assertSame(null, DevInstallGuard::violation($server, null));
});

test('D3.1: cli-server is exempt (php -S / `serve` is always docroot-rooted)', function () {
    assertSame(null, DevInstallGuard::violation(
        ['SCRIPT_NAME' => '/home/x/repo/bin/serve-router.php', 'REQUEST_URI' => '/login'],
        'local',
        'cli-server'
    ));
});

test('D3.1: local dev WITHOUT a SCRIPT_NAME (missing SERVER array entry) does not crash', function () {
    assertSame(null, DevInstallGuard::violation([], 'local'));
});
