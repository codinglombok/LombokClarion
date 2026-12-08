<?php

declare(strict_types=1);

use LombokClarion\Persistence\ConnectionConfig;
use LombokClarion\Persistence\ConnectionManager;
use LombokClarion\Persistence\EnvConnection;

/**
 * The EXTERNALLY-PROVIDED instances: live handles that no compiled
 * container can serialize (see `externallyProvided` in bootstrap/console.php).
 * Returned as id => instance so both boot paths bind the exact same objects:
 *
 *   - dev boot: bootstrap/services.php requires this and instance()s them
 *     into the live container before adding the compilable bindings;
 *   - optimized boot: public/index.php instance()s them into the
 *     CompiledContainer loaded from storage/services.compiled.php.
 *
 * One source of truth on purpose. Finding #40 (AUDIT-TRAIL) was the compiled
 * container being produced and verified but never LOADED — and the fix would
 * rot instantly if the externals wiring were duplicated per path.
 *
 * DB_DRIVER is HONOURED here (finding D7): sqlite (default) behaves exactly
 * as before; mysql | mariadb | pgsql build their DSN through
 * EnvConnection — the same class `doctor` reads, so a setting can never be
 * "praised by doctor but ignored by runtime" again. A failed server
 * connection throws a FORMATTED RuntimeException (driver + PDO message +
 * the two fixes people actually need) with the original PDOException kept
 * as $previous.
 *
 * @return array<class-string, object>
 */
return function (): array {
    $env = EnvConnection::environment();
    $driver = EnvConnection::driverFrom($env);

    if (!EnvConnection::isServerDriver($driver)) {
        if ($driver !== 'sqlite' && $driver !== '') {
            throw new RuntimeException(sprintf(
                'DB_DRIVER=%s is not supported. Supported values: sqlite (default), mysql, mariadb, pgsql. ' .
                'Fix .env, then run: php bin/lombokclarion doctor',
                $driver
            ));
        }

        // --- SQLite (default) — unchanged behaviour -----------------------
        $dbPath = getenv('DB_PATH') ?: (__DIR__ . '/../storage/database.sqlite');
        if (!is_dir(dirname($dbPath)) && $dbPath !== ':memory:') {
            mkdir(dirname($dbPath), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Default is `provided`: adopt the PDO above, never open a second handle
        // to the same file. `reporting` stays lazy; `tenants` is a {database}
        // template, unusable by name on purpose (Stage 10).
        $defaultConfig = ConnectionConfig::provided('sqlite', $pdo);
    } else {
        // --- mysql / mariadb / pgsql — built from env, validated ----------
        $conn = EnvConnection::forDriver($driver, $env);

        try {
            $pdo = new PDO(
                $conn->dsn,
                $conn->username,
                $conn->password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
        } catch (PDOException $e) {
            throw new RuntimeException(sprintf(
                "DB_DRIVER=%s failed to connect: %s\n"
                . "  1. Is the server running? (Laragon: tray menu > Start All — MySQL must turn green.)\n"
                . "  2. Does the database exist? Create it once: CREATE DATABASE <db> CHARACTER SET utf8mb4;\n"
                . "  3. Re-check .env: DB_HOST / DB_PORT / DB_DATABASE / DB_USERNAME / DB_PASSWORD.\n"
                . "Then run: php bin/lombokclarion doctor   (it probes server, database and credentials separately.)",
                $driver,
                $e->getMessage()
            ), 0, $e);
        }

        $defaultConfig = ConnectionConfig::provided($driver, $pdo);
    }

    $manager = new ConnectionManager([
        'default' => $defaultConfig,
        // `reporting` and `tenants` stay SQLite regardless of the default
        // driver: their DSNs are file paths. A server-driver app redefines
        // them with ConnectionConfig::dsn('<driver>', '<server DSN>') in its
        // own boot — these are the framework demo defaults, not promises.
        'reporting' => ConnectionConfig::dsn(
            'sqlite',
            'sqlite:' . (getenv('DB_REPORTING_PATH') ?: (__DIR__ . '/../storage/reporting.sqlite'))
        ),
        'tenants' => ConnectionConfig::template(
            'sqlite',
            getenv('DB_TENANT_DSN') ?: ('sqlite:' . __DIR__ . '/../storage/tenants/{database}.sqlite')
        ),
    ], default: 'default');

    return [
        PDO::class => $pdo,
        ConnectionManager::class => $manager,
    ];
};
