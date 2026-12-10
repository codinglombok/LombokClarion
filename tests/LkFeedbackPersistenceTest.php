<?php

declare(strict_types=1);

/**
 * Findings LK-B03 / LK-B04 / LK-D05 / LK-D07 / LK-D08 — the persistence
 * package's response to the project ERP feedback: driver-aware column types,
 * the trusted-DDL escape hatch, runner factories, insertOrIgnore, and the
 * pgsql RETURNING insert.
 */

use LombokClarion\Persistence\Migration;
use LombokClarion\Persistence\MigrationRunner;
use LombokClarion\Persistence\Exceptions\QueryException;
use LombokClarion\Persistence\QueryBuilder;
use LombokClarion\Persistence\SchemaBuilder;
use LombokClarion\Persistence\SchemaTypes;
use LombokClarion\Persistence\SeedContext;
use LombokClarion\Persistence\Seeder;
use LombokClarion\Persistence\SeederRunner;

final class RecordingPdoLk extends PDO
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

// ── LK-D07: SchemaTypes ─────────────────────────────────────────────────────

test('LK-D07: SchemaTypes pins per driver — pk', function () {
    assertSame('INTEGER PRIMARY KEY AUTOINCREMENT', (new SchemaTypes('sqlite'))->pk());
    assertSame('BIGSERIAL PRIMARY KEY', (new SchemaTypes('pgsql'))->pk());
    assertSame('BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', (new SchemaTypes('mysql'))->pk());
    assertSame('BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', (new SchemaTypes('mariadb'))->pk());
});

test('LK-D07: SchemaTypes pins per driver — timestampTz/blob/json/bool/text', function () {
    $sqlite = new SchemaTypes('sqlite');
    $pgsql = new SchemaTypes('pgsql');
    $mysql = new SchemaTypes('mysql');

    assertSame('TEXT', $sqlite->timestampTz());
    assertSame('TIMESTAMPTZ', $pgsql->timestampTz());
    assertSame('TIMESTAMP', $mysql->timestampTz());

    assertSame('BLOB', $sqlite->blob());
    assertSame('BYTEA', $pgsql->blob());
    assertSame('LONGBLOB', $mysql->blob());

    assertSame('TEXT', $sqlite->json());
    assertSame('JSONB', $pgsql->json());
    assertSame('JSON', $mysql->json());

    assertSame('INTEGER', $sqlite->bool());
    assertSame('BOOLEAN', $pgsql->bool());
    assertSame('TINYINT(1)', $mysql->bool());

    // Defaults compose driver-aware: TRUE literal on pgsql, 1/0 elsewhere.
    assertSame('BOOLEAN DEFAULT TRUE', $pgsql->bool(true));
    assertSame('BOOLEAN DEFAULT FALSE', $pgsql->bool(false));
    assertSame('INTEGER DEFAULT 1', $sqlite->bool(true));
    assertSame('TINYINT(1) DEFAULT 0', $mysql->bool(false));

    assertSame('TEXT', $sqlite->text());
});

test('LK-D07: SchemaBuilder::types() carries the builder driver and composes in DDL', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $schema = new SchemaBuilder($pdo, 'sqlite');
    assertSame('TEXT', $schema->types()->timestampTz(), 'types() must carry the builder driver');

    // Real execution: a dual-dialect migration using the vocabulary works.
    $schema->createTable('lk_events', [
        'id' => $schema->types()->pk(),
        'occurred_at' => $schema->types()->timestampTz() . ' NOT NULL',
        'payload' => $schema->types()->json(),
        'active' => $schema->types()->bool(true),
    ]);

    $row = $pdo->query("SELECT sql FROM sqlite_master WHERE name = 'lk_events'")->fetchColumn();
    assertStringContainsString('occurred_at" TEXT NOT NULL', $row);
    assertStringContainsString('active" INTEGER DEFAULT 1', $row);
});

// ── LK-B04: execTrustedDdl ──────────────────────────────────────────────────

test('LK-B04: execTrustedDdl runs driver-specific DDL from a migration (REVOKE is allowed)', function () {
    $recording = new RecordingPdoLk();
    $schema = new SchemaBuilder($recording, 'pgsql');

    $schema->execTrustedDdl('REVOKE UPDATE, DELETE ON audit_log FROM PUBLIC');

    // The pinned SQL reaches PDO::exec unchanged — that is the whole contract.
    assertSame(['REVOKE UPDATE, DELETE ON audit_log FROM PUBLIC'], $recording->statements);
});

test('LK-B04: execTrustedDdl still refuses non-DDL (the hatch cannot carry values)', function () {
    $schema = new SchemaBuilder(new RecordingPdoLk(), 'pgsql');

    try {
        $schema->execTrustedDdl('SELECT * FROM audit_log WHERE actor = ' . "'x'");
        fail('expected QueryException');
    } catch (QueryException $e) {
        assertStringContainsString('DDL only', $e->getMessage());
    }
});

test('LK-B04: execTrustedDdl executes for real on sqlite (CREATE VIEW shape)', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $schema = new SchemaBuilder($pdo, 'sqlite');
    $schema->createTable('t_events', ['id' => 'VARCHAR(8) PRIMARY KEY']);
    $schema->execTrustedDdl('CREATE VIEW v_recent AS SELECT id FROM t_events');

    assertSame('view', $pdo->query("SELECT type FROM sqlite_master WHERE name = 'v_recent'")->fetchColumn());
});

// ── LK-B03: runner factories ────────────────────────────────────────────────

final class Lk_FactoryMigration implements Migration
{
    public function __construct(public readonly string $marker = 'default')
    {
    }

    public function up(SchemaBuilder $schema): void
    {
        $schema->createTable('lk_factory_' . $this->marker, ['id' => 'VARCHAR(8) PRIMARY KEY']);
    }

    public function down(SchemaBuilder $schema): void
    {
        $schema->dropTable('lk_factory_' . $this->marker);
    }

    public function runsInTransaction(SchemaBuilder $schema): bool
    {
        return $schema->migrationsAreTransactionalByDefault();
    }
}

final class Lk_FactorySeeder implements Seeder
{
    public function __construct(public readonly string $label = 'default')
    {
    }

    public static function description(): string
    {
        return 'Factory-built seeder probe.';
    }

    public function seed(SeedContext $context): void
    {
        $context->table('lk_factory_seed')->insert(['id' => '1', 'label' => $this->label]);
    }
}

test('LK-B03: MigrationRunner honours a factory map — a migration with dependencies can be built', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $schema = new SchemaBuilder($pdo, 'sqlite');

    $runner = new MigrationRunner($pdo, $schema, 'sqlite', factories: [
        Lk_FactoryMigration::class => static fn (): Lk_FactoryMigration => new Lk_FactoryMigration('injected'),
    ]);

    $ran = $runner->migrate([Lk_FactoryMigration::class]);
    assertSame([Lk_FactoryMigration::class], $ran);

    // The factory's marker reached the DDL: the table name proves the
    // factory-built instance ran, not `new $class()`.
    assertSame('lk_factory_injected', $pdo->query("SELECT name FROM sqlite_master WHERE name LIKE 'lk_factory_%'")->fetchColumn());
});

test('LK-B03: MigrationRunner default stays new $class() (non-breaking)', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $runner = new MigrationRunner($pdo, new SchemaBuilder($pdo, 'sqlite'), 'sqlite');
    assertSame([Lk_FactoryMigration::class], $runner->migrate([Lk_FactoryMigration::class]));
    assertSame('lk_factory_default', $pdo->query("SELECT name FROM sqlite_master WHERE name LIKE 'lk_factory_%'")->fetchColumn());
});

test('LK-B03: SeederRunner honours a factory map (hasher-style dependencies are injectable)', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE lk_factory_seed (id VARCHAR(32) PRIMARY KEY, label VARCHAR(64) NOT NULL)');

    $manager = new LombokClarion\Persistence\ConnectionManager([
        'default' => LombokClarion\Persistence\ConnectionConfig::provided('sqlite', $pdo),
    ]);

    $runner = new SeederRunner($pdo, 'sqlite', factories: [
        Lk_FactorySeeder::class => static fn (): Lk_FactorySeeder => new Lk_FactorySeeder('from-factory'),
    ]);

    $context = new SeedContext($manager, new LombokClarion\Persistence\Factory(1));
    $ran = $runner->seed([Lk_FactorySeeder::class], $context);
    assertSame([Lk_FactorySeeder::class], $ran);

    assertSame('from-factory', $pdo->query('SELECT label FROM lk_factory_seed')->fetchColumn());
});

// ── LK-D05: insertOrIgnore ──────────────────────────────────────────────────

test('LK-D05: insertIgnoreClauses pins the per-driver shapes (no server needed)', function () {
    assertSame(['prefix' => 'INSERT OR IGNORE INTO', 'suffix' => null], QueryBuilder::insertIgnoreClauses('sqlite'));
    assertSame(['prefix' => 'INSERT IGNORE INTO', 'suffix' => null], QueryBuilder::insertIgnoreClauses('mariadb'));
    assertSame(['prefix' => 'INSERT INTO', 'suffix' => 'ON CONFLICT DO NOTHING'], QueryBuilder::insertIgnoreClauses('pgsql'));

    try {
        QueryBuilder::insertIgnoreClauses('oracle');
        fail('expected QueryException');
    } catch (QueryException $e) {
        assertStringContainsString('no ignore clause', $e->getMessage());
    }
});

test('LK-D05: insertOrIgnore skips duplicates and returns rows ACTUALLY inserted', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE lk_suppliers (alias VARCHAR(64) PRIMARY KEY, price_cents INTEGER NOT NULL)');

    $rows = new QueryBuilder($pdo, 'lk_suppliers');

    assertSame(1, $rows->insertOrIgnore(['alias' => 'ACME', 'price_cents' => 900]));
    // Duplicate: skipped, not thrown (the idempotent-seeder verb).
    assertSame(0, $rows->insertOrIgnore(['alias' => 'ACME', 'price_cents' => 900]));
    assertSame(1, $rows->insertOrIgnore(['alias' => 'ACME PRIMA', 'price_cents' => 950]));

    assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM lk_suppliers')->fetchColumn());
});

// ── LK-D08: insert returning ────────────────────────────────────────────────

test('LK-D08: insert(returning:) on a non-pgsql driver is an ERROR, not a silent ignore', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE lk_roles (id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(16) UNIQUE)');

    try {
        (new QueryBuilder($pdo, 'lk_roles'))->insert(['code' => 'ADMIN'], returning: 'id');
        fail('expected QueryException');
    } catch (QueryException $e) {
        assertStringContainsString('pgsql only', $e->getMessage());
    }
});

test('LK-D08: insert() without returning is unchanged (lastInsertId)', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE lk_roles2 (id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(16) UNIQUE)');

    $id = (new QueryBuilder($pdo, 'lk_roles2'))->insert(['code' => 'ADMIN']);

    assertSame('1', $id);
    assertSame('ADMIN', $pdo->query('SELECT code FROM lk_roles2 WHERE id = 1')->fetchColumn());
});
