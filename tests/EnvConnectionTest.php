<?php

declare(strict_types=1);

/**
 * Finding D7 — the env → DSN contract (EnvConnection), pinned WITHOUT any
 * server. This is the class both boot (bootstrap/externals.php) and doctor
 * read, so a setting can never again be "praised by doctor but ignored by
 * the runtime".
 *
 * Also pinned here: externals.php honours DB_DRIVER — a dead MySQL server
 * produces a FORMATTED RuntimeException (driver + fixes + doctor hint) with
 * the original PDOException as $previous (findings D7.2 / D18.3), instead
 * of a bare PDO fatal at an irrelevant line.
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use LombokClarion\Persistence\EnvConnection;
use LombokClarion\Persistence\Exceptions\QueryException;

/** Run a closure under temporary DB_* env values (null = key absent). */
function envconn_with_env(array $values, Closure $fn): mixed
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
        foreach ($original as $key => $old) {
            if ($old === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $old);
            }
        }
    }
}

function envconn_vars(array $overrides = []): array
{
    return array_merge([
        'DB_DRIVER' => false,
        'DB_HOST' => false,
        'DB_PORT' => false,
        'DB_DATABASE' => false,
        'DB_USERNAME' => false,
        'DB_PASSWORD' => false,
        'DB_CHARSET' => false,
        'DB_DSN' => false,
    ], $overrides);
}

test('D7: mysql builds a complete DSN from discrete vars with Laragon-friendly defaults', function () {
    $conn = EnvConnection::forDriver('mysql', envconn_vars([
        'DB_DRIVER' => 'mysql',
        'DB_DATABASE' => 'my_app',
    ]));

    assertSame('mysql:host=127.0.0.1;port=3306;dbname=my_app;charset=utf8mb4', $conn->dsn);
    assertSame('pdo_mysql', $conn->requiredExtension);
    assertSame('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', $conn->serverDsn());
});

test('D7: mariadb uses the mysql DSN prefix but keeps its own driver name', function () {
    $conn = EnvConnection::forDriver('mariadb', envconn_vars([
        'DB_DRIVER' => 'mariadb',
        'DB_DATABASE' => 'my_app',
    ]));

    assertSame('mysql:host=127.0.0.1;port=3306;dbname=my_app;charset=utf8mb4', $conn->dsn);
    assertSame('pdo_mysql', $conn->requiredExtension);
    assertSame('mariadb', $conn->driver);
});

test('D7: pgsql defaults to port 5432 and omits charset', function () {
    $conn = EnvConnection::forDriver('pgsql', envconn_vars([
        'DB_DRIVER' => 'pgsql',
        'DB_DATABASE' => 'my_app',
    ]));

    assertSame('pgsql:host=127.0.0.1;port=5432;dbname=my_app', $conn->dsn);
    assertSame('pdo_pgsql', $conn->requiredExtension);
});

test('D7: an EMPTY DB_PASSWORD is preserved, not collapsed into unset (Laragon root has none)', function () {
    $conn = EnvConnection::forDriver('mysql', envconn_vars([
        'DB_DRIVER' => 'mysql',
        'DB_DATABASE' => 'my_app',
        'DB_USERNAME' => 'root',
        'DB_PASSWORD' => '',
    ]));

    assertSame('root', $conn->username);
    assertSame('', $conn->password);
});

test('D7: DB_HOST/DB_PORT/DB_CHARSET overrides land in the DSN', function () {
    $conn = EnvConnection::forDriver('mysql', envconn_vars([
        'DB_DRIVER' => 'mysql',
        'DB_HOST' => '10.0.0.8',
        'DB_PORT' => '3307',
        'DB_DATABASE' => 'erp',
        'DB_CHARSET' => 'latin1',
    ]));

    assertSame('mysql:host=10.0.0.8;port=3307;dbname=erp;charset=latin1', $conn->dsn);
});

test('D7: a missing DB_DATABASE names the fix (CREATE DATABASE + utf8mb4)', function () {
    try {
        EnvConnection::forDriver('mysql', envconn_vars(['DB_DRIVER' => 'mysql']));
        fail('expected QueryException');
    } catch (QueryException $e) {
        assertStringContainsString('DB_DATABASE', $e->getMessage());
        assertStringContainsString('CREATE DATABASE', $e->getMessage());
        assertStringContainsString('CHARACTER SET utf8mb4', $e->getMessage());
    }
});

test('D7: DSN-injection attempts in components are refused (";", "=", whitespace)', function () {
    foreach ([
        'DB_HOST' => 'host;dbname=evil',
        'DB_DATABASE' => 'app=bad',
        'DB_CHARSET' => 'utf8 with space',
    ] as $key => $value) {
        try {
            EnvConnection::forDriver('mysql', envconn_vars([
                'DB_DRIVER' => 'mysql',
                'DB_DATABASE' => 'my_app',
                $key => $value,
            ]));
            fail("expected QueryException for $key");
        } catch (QueryException $e) {
            assertStringContainsString($key, $e->getMessage());
        }
    }
});

test('D7: DB_PORT must be a real port number', function () {
    foreach (['abc', '0', '99999', '3306;dbname=x'] as $bad) {
        try {
            EnvConnection::forDriver('mysql', envconn_vars([
                'DB_DRIVER' => 'mysql',
                'DB_DATABASE' => 'my_app',
                'DB_PORT' => $bad,
            ]));
            fail("expected QueryException for port \"$bad\"");
        } catch (QueryException $e) {
            assertStringContainsString('DB_PORT', $e->getMessage());
        }
    }
});

test('D7: full DB_DSN override wins over every discrete variable', function () {
    $conn = EnvConnection::forDriver('mysql', envconn_vars([
        'DB_DRIVER' => 'mysql',
        'DB_HOST' => 'ignored',
        'DB_DATABASE' => 'ignored',
        'DB_DSN' => 'mysql:unix_socket=/tmp/mysql.sock;dbname=my_app',
    ]));

    assertSame('mysql:unix_socket=/tmp/mysql.sock;dbname=my_app', $conn->dsn);
    assertSame('mysql:unix_socket=/tmp/mysql.sock', $conn->serverDsn());
});

test('D7: a DB_DSN for a DIFFERENT driver is rejected', function () {
    try {
        EnvConnection::forDriver('pgsql', envconn_vars([
            'DB_DRIVER' => 'pgsql',
            'DB_DSN' => 'mysql:host=x;dbname=y',
        ]));
        fail('expected QueryException');
    } catch (QueryException $e) {
        assertStringContainsString('pgsql:', $e->getMessage());
    }
});

test('D7: requiredExtension maps from ONE place — the same map doctor uses', function () {
    assertSame('pdo_sqlite', EnvConnection::requiredExtension('sqlite'));
    assertSame('pdo_mysql', EnvConnection::requiredExtension('mysql'));
    assertSame('pdo_mysql', EnvConnection::requiredExtension('mariadb'));
    assertSame('pdo_pgsql', EnvConnection::requiredExtension('pgsql'));

    try {
        EnvConnection::requiredExtension('oracle');
        fail('expected QueryException');
    } catch (QueryException $e) {
        assertStringContainsString('DB_DRIVER', $e->getMessage());
    }
});

test('D7: driverFrom defaults to sqlite and isServerDriver classifies', function () {
    assertSame('sqlite', EnvConnection::driverFrom(envconn_vars()));
    assertSame('mysql', EnvConnection::driverFrom(envconn_vars(['DB_DRIVER' => 'MYSQL'])));
    assertTrue(EnvConnection::isServerDriver('mariadb'));
    assertFalse(EnvConnection::isServerDriver('sqlite'));
    assertFalse(EnvConnection::isServerDriver(''));
});

test('D7: externals.php HONOURS DB_DRIVER — a dead server throws the FORMATTED message with $previous', function () {
    $externals = require __DIR__ . '/../bootstrap/externals.php';

    envconn_with_env([
        'DB_DRIVER' => 'mysql',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '1', // closed port: connection refused immediately
        'DB_DATABASE' => 'my_app',
        'DB_USERNAME' => 'root',
        'DB_PASSWORD' => '',
    ], function () use ($externals): void {
        try {
            $externals();
            fail('expected RuntimeException for a dead server');
        } catch (RuntimeException $e) {
            assertStringContainsString('DB_DRIVER=mysql', $e->getMessage());
            assertStringContainsString('Start All', $e->getMessage());
            assertStringContainsString('php bin/lombokclarion doctor', $e->getMessage());
            assertTrue($e->getPrevious() instanceof PDOException, 'the original PDOException must ride along as $previous');
        }
    });
});

test('D7: externals.php sqlite path is UNCHANGED when DB_DRIVER is unset', function () {
    $externals = require __DIR__ . '/../bootstrap/externals.php';

    envconn_with_env([
        'DB_DRIVER' => null,
        'DB_PATH' => ':memory:',
    ], function () use ($externals): void {
        $handles = $externals();

        assertTrue($handles[PDO::class] instanceof PDO);
        assertTrue($handles[LombokClarion\Persistence\ConnectionManager::class] instanceof LombokClarion\Persistence\ConnectionManager);
        assertSame('sqlite', $handles[LombokClarion\Persistence\ConnectionManager::class]->driver('default'));
    });
});
