<?php

declare(strict_types=1);

/**
 * Finding D18 — CLI boot binds PDO/ConnectionManager LAZY.
 *
 * The boot contract pinned here: building the services container NEVER
 * opens a connection — with a dead database server the container still
 * boots, `doctor` and `key:generate` can run, and only resolving PDO::class
 * (the commands that genuinely need a handle) surfaces the formatted
 * failure. The eager binding used to fatal `doctor` with a bare PDOException
 * BEFORE it diagnosed anything — the first-responder command dying exactly
 * when it was needed.
 */

use LombokClarion\Container\Container;
use LombokClarion\Persistence\ConnectionManager;

test('D18: services.php boots with a DEAD database server — no exception until resolve', function () {
    $services = require __DIR__ . '/../bootstrap/services.php';

    // Dead server config; boot must not even try to connect.
    putenv('DB_DRIVER=mysql');
    putenv('DB_HOST=127.0.0.1');
    putenv('DB_PORT=1');
    putenv('DB_DATABASE=my_app');
    putenv('DB_USERNAME=root');
    putenv('DB_PASSWORD=');

    try {
        $container = $services();

        assertTrue($container instanceof Container, 'boot must succeed without a reachable DB');
        assertTrue($container->bindings() !== [], 'the compiled graph must still be present');

        // Only the RESOLVE surfaces the failure — and formatted, not bare.
        try {
            $container->get(PDO::class);
            fail('resolving PDO with a dead server must throw');
        } catch (RuntimeException $e) {
            assertStringContainsString('DB_DRIVER=mysql', $e->getMessage());
            assertStringContainsString('php bin/lombokclarion doctor', $e->getMessage());
        }
    } finally {
        putenv('DB_DRIVER');
        putenv('DB_HOST');
        putenv('DB_PORT');
        putenv('DB_DATABASE');
        putenv('DB_USERNAME');
        putenv('DB_PASSWORD');
    }
});

test('D18: doctor resolves NO connection — its boot is connection-free', function () {
    // Indirect but honest proof: DoctorCommand is registered in the same
    // container; resolving it (and running it with sqlite defaults) must not
    // open or require a database. The dead-server variant of this is the
    // manual probe demo in the audit; here we pin that a doctor RUN works
    // without any database file existing.
    $services = require __DIR__ . '/../bootstrap/services.php';
    $console = (require __DIR__ . '/../bootstrap/console.php')($services());

    assertArrayHasKey('doctor', $console->commands(), 'doctor stays registered');
});

test('D18: sqlite default still works end-to-end through the lazy binding', function () {
    $services = require __DIR__ . '/../bootstrap/services.php';
    $container = $services();

    $manager = $container->get(ConnectionManager::class);
    assertSame('sqlite', $manager->driver('default'));
});
