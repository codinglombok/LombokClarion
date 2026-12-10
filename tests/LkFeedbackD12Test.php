<?php

declare(strict_types=1);

/**
 * LK-D12 (ERP Fase 5 Keuangan & Periode, 2026-12-07) — data migrations had
 * no sanctioned path. Verified symptoms: SchemaBuilder::execTrustedDdl()
 * correctly rejects `INSERT INTO new SELECT …` (TrustedDdl::mark is DDL-only),
 * SchemaBuilder hid its PDO, and MigrateCommand/SeedCommand built their
 * runners WITHOUT the LK-B03 factories map — so a migration with a
 * constructor dependency (a PDO for a backfill, a hasher, a clock) was
 * unrunnable from the CLI. ERP Fase 5 had to express its TD-27 need
 * (period_id NOT NULL + FK) as pure-DDL triggers because that happened to
 * be expressible; a plain backfill would not have been.
 *
 * The fix: SchemaBuilder::statement($sql, $bindings) (trusted, placeholder-
 * bound DML — the DML sibling of execTrustedDdl), MigrateCommand +
 * SeedCommand carry the factories map, and TrustedDdl's rejection message
 * points to the new hatch.
 */

use LombokClarion\Console\BuiltIn\MigrateCommand;
use LombokClarion\Console\BuiltIn\SeedCommand;
use LombokClarion\Console\ConsoleKernel;
use LombokClarion\Container\Container;
use LombokClarion\Persistence\ConnectionConfig;
use LombokClarion\Persistence\ConnectionManager;
use LombokClarion\Persistence\Exceptions\QueryException;
use LombokClarion\Persistence\Migration;
use LombokClarion\Persistence\MigrationRunner;
use LombokClarion\Persistence\SchemaBuilder;
use LombokClarion\Persistence\SeedContext;
use LombokClarion\Persistence\Seeder;

function d12Pdo(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    return $pdo;
}

/**
 * The exact LK-D12 scenario: SQLite has no ALTER COLUMN SET NOT NULL — the
 * idiomatic path is a table rebuild (CREATE new → backfill INSERT…SELECT →
 * DROP old → RENAME). The backfill is DML carrying no user values, which is
 * precisely what execTrustedDdl() must reject and statement() must allow.
 */
final class Test_RebuildPaymentsMigration implements Migration
{
    public function up(SchemaBuilder $schema): void
    {
        $t = $schema->types();

        $schema->createTable('payments_new', [
            'id' => $t->pk(),
            'order_id' => 'INTEGER NOT NULL',
            'amount' => 'INTEGER NOT NULL',
        ]);

        // The line execTrustedDdl() rejects — placeholders are not possible
        // inside INSERT…SELECT, and no user value is involved: trusted
        // migration code, zero bindings, static analysis passes.
        $moved = $schema->statement(
            'INSERT INTO payments_new (id, order_id, amount) SELECT id, order_id, amount FROM payments'
        );
        if ($moved !== 2) {
            throw new RuntimeException("backfill expected 2 rows, moved $moved");
        }

        $schema->dropTable('payments');
        $schema->execTrustedDdl('ALTER TABLE payments_new RENAME TO payments');
    }

    public function down(SchemaBuilder $schema): void
    {
    }

    public function runsInTransaction(SchemaBuilder $schema): bool
    {
        return true;
    }
}

/** No-op migration untuk test non-breaking (mirip Test_NoopMigration ConsoleTest). */
final class Test_RebuildNoopMigration implements Migration
{
    public function up(SchemaBuilder $schema): void
    {
    }

    public function down(SchemaBuilder $schema): void
    {
    }

    public function runsInTransaction(SchemaBuilder $schema): bool
    {
        return false;
    }
}

/**
 * A migration with a constructor dependency — unrunnable via `new $class()`
 * before MigrateCommand carried factories (LK-D12 symptom 2).
 */
final class Test_PdoDependentMigration implements Migration
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function up(SchemaBuilder $schema): void
    {
        $schema->statement(
            'INSERT INTO dep_log (note, quoted) VALUES (?, ?)',
            ['from-factory', "O'Brien said \"hi\""]
        );
    }

    public function down(SchemaBuilder $schema): void
    {
    }

    public function runsInTransaction(SchemaBuilder $schema): bool
    {
        return true;
    }
}

final class Test_PdoDependentSeeder implements Seeder
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function seed(SeedContext $context): void
    {
        $this->pdo->exec("INSERT INTO dep_log (note, quoted) VALUES ('from-seeder', 'x')");
    }

    public static function description(): string
    {
        return 'LK-D12 fixture seeder with a PDO dependency';
    }
}

test('LK-D12: SchemaBuilder::statement() menjalankan DML ber-placeholder, kembalikan affected rows', function () {
    $pdo = d12Pdo();
    $schema = new SchemaBuilder($pdo, 'sqlite');
    $schema->createTable('notes', ['id' => $schema->types()->pk(), 'note' => 'TEXT NOT NULL']);

    assertSame(1, $schema->statement('INSERT INTO notes (note) VALUES (?)', ['pertama']));
    assertSame(1, $schema->statement('INSERT INTO notes (note) VALUES (:n)', ['n' => "O'Brien"]));
    // Dua placeholder bernama dalam satu statement — nilai terikat terpisah
    // dari SQL; kutip di dalam nilai tidak merusak apa pun. WHERE mengecualikan
    // O'Brien, jadi hanya baris 'pertama' yang berubah.
    assertSame(1, $schema->statement(
        'UPDATE notes SET note = :new WHERE note <> :skip',
        ['new' => 'diganti', 'skip' => "O'Brien"]
    ));
    assertSame(1, $schema->statement('DELETE FROM notes WHERE note = ?', ["O'Brien"]));

    // Liter statis di SQL migrasi (bukan nilai runtime) tetap sah.
    assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM notes WHERE note = 'diganti'")->fetchColumn());
});

test('LK-D12: execTrustedDdl() tetap menolak DML, pesannya menunjuk ke statement(), eksekusi tidak terjadi', function () {
    $pdo = d12Pdo();
    $schema = new SchemaBuilder($pdo, 'sqlite');
    $schema->createTable('notes', ['id' => $schema->types()->pk(), 'note' => 'TEXT']);

    $e = null;
    try {
        $schema->execTrustedDdl("INSERT INTO notes (note) VALUES ('laundered')");
    } catch (QueryException $caught) {
        $e = $caught;
    }

    assertSame(QueryException::class, $e::class);
    assertSame(
        true,
        str_contains($e->getMessage(), 'SchemaBuilder::statement($sql, $bindings)'),
        'pesan TrustedDdl harus menunjuk pintu DML yang baru (LK-D12 saran 3: petunjuk, bukan tebakan)'
    );
    // Penolakan benar-benar menahan statement — tidak ada baris terselundup.
    assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM notes')->fetchColumn());
});

test('LK-D12: rebuild-tabel (CREATE → backfill statement → DROP → RENAME) jalan utuh via MigrationRunner', function () {
    $pdo = d12Pdo();
    $pdo->exec('CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, amount INTEGER NOT NULL)');
    $pdo->exec('INSERT INTO payments (order_id, amount) VALUES (7, 15000), (8, 25000)');

    $runner = new MigrationRunner($pdo, new SchemaBuilder($pdo, 'sqlite'), 'sqlite');
    assertSame([Test_RebuildPaymentsMigration::class], $runner->migrate([Test_RebuildPaymentsMigration::class]));

    // Data selamat, tabel berganti nama, kolom order_id kini NOT NULL.
    $rows = $pdo->query('SELECT id, order_id, amount FROM payments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    assertSame([['id' => 1, 'order_id' => 7, 'amount' => 15000], ['id' => 2, 'order_id' => 8, 'amount' => 25000]], $rows);

    assertThrows(PDOException::class, fn () => $pdo->exec('INSERT INTO payments (order_id, amount) VALUES (NULL, 5000)'));

    // Idempoten: run kedua tidak mengulang apa pun.
    assertSame([], $runner->migrate([Test_RebuildPaymentsMigration::class]));
});

test('LK-D12: MigrateCommand membawa factories — migrasi ber-dependensi PDO kini bisa jalan dari CLI', function () {
    $pdo = d12Pdo();
    $pdo->exec('CREATE TABLE dep_log (id INTEGER PRIMARY KEY AUTOINCREMENT, note TEXT NOT NULL, quoted TEXT)');
    $manager = new ConnectionManager([
        'default' => ConnectionConfig::provided('sqlite', $pdo),
    ], default: 'default');

    $container = new Container();
    $container->singleton(MigrateCommand::class, fn () => new MigrateCommand(
        $manager,
        [Test_PdoDependentMigration::class],
        factories: [Test_PdoDependentMigration::class => fn () => new Test_PdoDependentMigration($pdo)],
    ));
    $console = new ConsoleKernel($container);
    $console->register(MigrateCommand::class);

    ob_start();
    $exit = $console->handle(['migrate']);
    $output = ob_get_clean();

    assertSame(0, $exit);
    assertSame(true, str_contains($output, 'Migrated: ' . Test_PdoDependentMigration::class));

    // Efek migrasi terlihat — termasuk nilai terikat yang mengandung kutip.
    $row = $pdo->query('SELECT note, quoted FROM dep_log')->fetch(PDO::FETCH_ASSOC);
    assertSame(['note' => 'from-factory', 'quoted' => 'O\'Brien said "hi"'], $row);

    // Run kedua: sudah tercatat, tidak mengulang.
    ob_start();
    $exit = $console->handle(['migrate']);
    $output = ob_get_clean();
    assertSame(0, $exit);
    assertSame(true, str_contains($output, 'Nothing to migrate'));
});

test('LK-D12: MigrateCommand tanpa factories tetap bekerja (non-breaking, migrasi no-arg)', function () {
    $manager = new ConnectionManager([
        'default' => ConnectionConfig::provided('sqlite', d12Pdo()),
    ], default: 'default');

    $container = new Container();
    $container->singleton(MigrateCommand::class, fn () => new MigrateCommand($manager, [Test_RebuildNoopMigration::class]));
    $console = new ConsoleKernel($container);
    $console->register(MigrateCommand::class);

    ob_start();
    $exit = $console->handle(['migrate']);
    $output = ob_get_clean();

    assertSame(0, $exit);
    assertSame(true, str_contains($output, 'Migrated: Test_RebuildNoopMigration'));
});

test('LK-D12: SeedCommand membawa factories — seeder ber-dependensi PDO kini bisa jalan dari CLI', function () {
    $pdo = d12Pdo();
    $pdo->exec('CREATE TABLE dep_log (id INTEGER PRIMARY KEY AUTOINCREMENT, note TEXT NOT NULL, quoted TEXT)');
    $manager = new ConnectionManager([
        'default' => ConnectionConfig::provided('sqlite', $pdo),
    ], default: 'default');

    $container = new Container();
    $container->singleton(SeedCommand::class, fn () => new SeedCommand(
        $manager,
        [Test_PdoDependentSeeder::class],
        1,
        factories: [Test_PdoDependentSeeder::class => fn () => new Test_PdoDependentSeeder($pdo)],
    ));
    $console = new ConsoleKernel($container);
    $console->register(SeedCommand::class);

    ob_start();
    $exit = $console->handle(['seed']);
    $output = ob_get_clean();

    assertSame(0, $exit);
    assertSame(true, str_contains($output, 'Seeded: ' . Test_PdoDependentSeeder::class));
    assertSame('from-seeder', (string) $pdo->query('SELECT note FROM dep_log')->fetchColumn());
});
