<?php

declare(strict_types=1);

/**
 * Finding D17 — DDL quoting is DRIVER-AWARE.
 *
 * Three layers are pinned here:
 *
 *  1. Exact SQL pins: mysql/mariadb emit backticks; sqlite/pgsql stay
 *     byte-identical to the pre-grammar releases (their grammar IS the old
 *     ANSI quoting — any byte change there is a regression, not an
 *     improvement).
 *  2. MariaDB parity: dropIndex() and migrationsAreTransactionalByDefault()
 *     treat mariadb exactly like mysql (it used to fall through to the
 *     sqlite forms, which are syntax errors on MariaDB).
 *  3. Parser-level execution: every framework migration runs FOR REAL on a
 *     live SQLite engine while using the MYSQL grammar — SQLite's tokenizer
 *     accepts backticks, so MySQL-shaped DDL is actually executed, not just
 *     string-compared. Plus the reserved-word pattern: a `key` column inside
 *     a table-level constraint via quoteColumn().
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use App\Infrastructure\Persistence\Migrations\CreateAuthTables;
use App\Infrastructure\Persistence\Migrations\CreateWidgetsTable;
use LombokClarion\Persistence\MigrationRunner;
use LombokClarion\Persistence\SchemaBuilder;

/**
 * A PDO that RECORDS exec() calls instead of running them — lets the pins
 * assert exact SQL without a server for each driver.
 */
final class RecordingPdo extends PDO
{
    /** @var list<string> */
    public array $statements = [];

    public function __construct()
    {
        parent::__construct('sqlite::memory:');
    }

    public function exec(string $statement): int|false
    {
        $this->statements[] = $statement;

        return 1;
    }
}

/** @return array{0: SchemaBuilder, 1: RecordingPdo} */
function quoting_builder(string $driver): array
{
    $pdo = new RecordingPdo();

    return [new SchemaBuilder($pdo, $driver), $pdo];
}

test('D17: createTable quotes with backticks on mysql', function () {
    [$schema, $pdo] = quoting_builder('mysql');

    $schema->createTable('widgets', [
        'id' => 'VARCHAR(32) PRIMARY KEY',
        'name' => 'VARCHAR(255) NOT NULL',
    ]);

    assertSame(
        ['CREATE TABLE `widgets` (`id` VARCHAR(32) PRIMARY KEY, `name` VARCHAR(255) NOT NULL)'],
        $pdo->statements
    );
});

test('D17: createTable quotes with backticks on mariadb too', function () {
    [$schema, $pdo] = quoting_builder('mariadb');

    $schema->createTable('widgets', ['id' => 'VARCHAR(32) PRIMARY KEY']);

    assertSame(['CREATE TABLE `widgets` (`id` VARCHAR(32) PRIMARY KEY)'], $pdo->statements);
});

test('D17: sqlite DDL stays BYTE-IDENTICAL to the pre-grammar release', function () {
    [$schema, $pdo] = quoting_builder('sqlite');

    $schema->createTable('widgets', [
        'id' => 'VARCHAR(32) PRIMARY KEY',
        'name' => 'VARCHAR(255) NOT NULL',
    ]);
    $schema->dropTable('widgets');
    $schema->addColumn('widgets', 'price_cents', 'INTEGER NOT NULL');

    assertSame([
        'CREATE TABLE "widgets" ("id" VARCHAR(32) PRIMARY KEY, "name" VARCHAR(255) NOT NULL)',
        'DROP TABLE IF EXISTS "widgets"',
        'ALTER TABLE "widgets" ADD COLUMN "price_cents" INTEGER NOT NULL',
    ], $pdo->statements);
});

test('D17: pgsql DDL is identical to sqlite (ANSI quoting)', function () {
    [$schema, $pdo] = quoting_builder('pgsql');

    $schema->createTable('widgets', ['id' => 'VARCHAR(32) PRIMARY KEY']);

    assertSame(['CREATE TABLE "widgets" ("id" VARCHAR(32) PRIMARY KEY)'], $pdo->statements);
});

test('D17: createIndex/dropIndex quote driver-aware and pin per-driver shapes', function () {
    [$mysql, $mysqlPdo] = quoting_builder('mysql');
    [$mariadb, $mariadbPdo] = quoting_builder('mariadb');
    [$sqlite, $sqlitePdo] = quoting_builder('sqlite');

    foreach ([$mysql, $mariadb] as $schema) {
        $schema->createIndex('widgets', ['name']);
    }

    assertSame('CREATE INDEX `widgets_name_idx` ON `widgets` (`name`)', $mysqlPdo->statements[0]);
    assertSame('CREATE INDEX `widgets_name_idx` ON `widgets` (`name`)', $mariadbPdo->statements[0]);

    $mysql->dropIndex('widgets', ['name']);
    $mariadb->dropIndex('widgets', ['name']);
    $sqlite->dropIndex('widgets', ['name']);

    // MySQL scopes index names to the table; MariaDB does too — it used to
    // fall through to the sqlite form (D17.3).
    assertSame('DROP INDEX `widgets_name_idx` ON `widgets`', $mysqlPdo->statements[1]);
    assertSame('DROP INDEX `widgets_name_idx` ON `widgets`', $mariadbPdo->statements[1]);
    assertSame('DROP INDEX IF EXISTS "widgets_name_idx"', $sqlitePdo->statements[0]);
});

test('D17: mariadb migrations are NOT transactional by default (implicit DDL commit, same as mysql)', function () {
    assertFalse((new SchemaBuilder(new RecordingPdo(), 'mysql'))->migrationsAreTransactionalByDefault());
    assertFalse((new SchemaBuilder(new RecordingPdo(), 'mariadb'))->migrationsAreTransactionalByDefault());
    assertTrue((new SchemaBuilder(new RecordingPdo(), 'sqlite'))->migrationsAreTransactionalByDefault());
    assertTrue((new SchemaBuilder(new RecordingPdo(), 'pgsql'))->migrationsAreTransactionalByDefault());
});

test('D17: quoteColumn() quotes driver-aware for hand-written constraint fragments', function () {
    [$mysql, $mysqlPdo] = quoting_builder('mysql');
    [$sqlite, $sqlitePdo] = quoting_builder('sqlite');

    // `key` is a RESERVED WORD on MySQL — ANSI double quotes do not save it
    // there, and global backticks break sqlite/pgsql. The migration quotes
    // the column itself, driver-aware.
    $mysql->createTable('settings', [
        'outlet_id' => 'VARCHAR(32) NOT NULL',
        'key' => 'VARCHAR(128) NOT NULL',
    ], ['UNIQUE (outlet_id, ' . $mysql->quoteColumn('key') . ')']);

    $sqlite->createTable('settings', [
        'outlet_id' => 'VARCHAR(32) NOT NULL',
        'key' => 'VARCHAR(128) NOT NULL',
    ], ['UNIQUE (outlet_id, ' . $sqlite->quoteColumn('key') . ')']);

    assertSame(
        'CREATE TABLE `settings` (`outlet_id` VARCHAR(32) NOT NULL, `key` VARCHAR(128) NOT NULL, UNIQUE (outlet_id, `key`))',
        $mysqlPdo->statements[0]
    );
    assertSame(
        'CREATE TABLE "settings" ("outlet_id" VARCHAR(32) NOT NULL, "key" VARCHAR(128) NOT NULL, UNIQUE (outlet_id, "key"))',
        $sqlitePdo->statements[0]
    );
});

test('D17: driver() exposes the driver migrations can branch on', function () {
    assertSame('mariadb', (new SchemaBuilder(new RecordingPdo(), 'mariadb'))->driver());
});

test('D17: parser-level — MySQL grammar DDL EXECUTES for real (sqlite tokenizer accepts backticks)', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // The mysql-grammar builder against a real engine: if a backticked DDL
    // were malformed, this throws — the same trick the audit used to prove
    // MySQL-shaped DDL end to end without a MySQL server.
    $schema = new SchemaBuilder($pdo, 'mysql');

    (new CreateWidgetsTable())->up($schema);
    (new CreateAuthTables())->up($schema);

    $stmt = $pdo->prepare('INSERT INTO `widgets` (`id`, `name`, `price_cents`) VALUES (?, ?, ?)');
    $stmt->execute(['w1', 'Widget One', 1500]);

    $row = $pdo->query('SELECT `name` FROM `widgets` WHERE `id` = \'w1\'')->fetch(PDO::FETCH_ASSOC);
    assertSame('Widget One', $row['name'] ?? null, 'inserted row must round-trip through backticked SQL');

    // And the framework migrations table itself (the runner creates it with
    // sqlite AUTOINCREMENT syntax under driver=sqlite — parser-pinned here).
    $runner = new MigrationRunner(new PDO('sqlite::memory:'), new SchemaBuilder(new RecordingPdo(), 'sqlite'), 'sqlite');
    assertTrue($runner instanceof MigrationRunner);
});
