<?php

declare(strict_types=1);

/**
 * LK-D11 (ERP Fase 3 Payroll, 2026-12-07) — alias FROM dan alias kolom AS
 * untuk proyeksi join. Sebelum fix: `new QueryBuilder($pdo, 'worker_attendance wa')`
 * ditolak validator identifier, dan `select('wa.id AS id')` mengutip
 * "id AS id" sebagai SATU identifier — kolom join tanpa alias hasilnya
 * duplikat ("id" dari setiap tabel) dan PDO::FETCH_ASSOC menyisakan yang
 * terakhir saja. ERP menutupi kebutuhannya dengan PDO prepared langsung
 * (TD-30); test ini mengunci API builder-nya memakai bentuk query yang sama.
 */

use LombokClarion\Persistence\Exceptions\QueryException;
use LombokClarion\Persistence\Grammar;
use LombokClarion\Persistence\MySqlGrammar;
use LombokClarion\Persistence\QueryBuilder;

function d11Fixtures(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE worker_roles (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL, name TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE workers (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT NOT NULL, role_id INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE schools (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE worker_attendance (id INTEGER PRIMARY KEY AUTOINCREMENT, work_date TEXT NOT NULL, worker_id INTEGER NOT NULL, days_worked REAL NOT NULL, daily_rate INTEGER NOT NULL, school_id INTEGER)');
    $pdo->exec("INSERT INTO worker_roles (code, name) VALUES ('ID-01', 'Koordinator'), ('ID-02', 'Relawan')");
    $pdo->exec("INSERT INTO workers (full_name, role_id) VALUES ('Bu Sari', 1), ('Pak Budi', 2)");
    $pdo->exec("INSERT INTO schools (name) VALUES ('SDN 1')");
    $pdo->exec("INSERT INTO worker_attendance (work_date, worker_id, days_worked, daily_rate, school_id) VALUES
        ('2026-12-07', 1, 1.0, 75000, 1), ('2026-12-07', 2, 0.5, 50000, NULL)");
}

function d11Projection(QueryBuilder $q): QueryBuilder
{
    // Bentuk yang sama dengan PdoWorkerAttendanceRepository::forDateWithWorker
    // (bentuk query ERP Fase 3), kini lewat API builder.
    return $q->selectAs([
        'wa.id' => 'id',
        'wa.work_date' => 'work_date',
        'wa.worker_id' => 'worker_id',
        'wa.days_worked' => 'days_worked',
        'wa.daily_rate' => 'daily_rate',
        'wa.school_id' => 'school_id',
        'w.full_name' => 'worker_name',
        'r.code' => 'role_code',
        'r.name' => 'role_name',
        's.name' => 'school_name',
    ])
        ->join('workers', 'wa.worker_id', '=', 'w.id', alias: 'w')
        ->join('worker_roles', 'w.role_id', '=', 'r.id', alias: 'r')
        ->leftJoin('schools', 'wa.school_id', '=', 's.id', alias: 's')
        ->where('wa.work_date', '=', '2026-12-07')
        ->orderBy('w.full_name');
}

// ── SQL generation ───────────────────────────────────────────────────────────

test('LK-D11: constructor alias renders FROM "table" AS "alias"', function () {
    $pdo = new PDO('sqlite::memory:');
    $q = new QueryBuilder($pdo, 'worker_attendance', alias: 'wa');
    [$sql] = $q->toSql();
    assertSame('SELECT * FROM "worker_attendance" AS "wa"', $sql);
});

test('LK-D11: selectAs quotes ref and alias separately', function () {
    $pdo = new PDO('sqlite::memory:');
    $q = (new QueryBuilder($pdo, 'worker_attendance', alias: 'wa'))
        ->selectAs(['wa.id' => 'id', 'w.full_name' => 'worker_name']);
    [$sql] = $q->toSql();
    assertStringContainsString('"wa"."id" AS "id"', $sql);
    assertStringContainsString('"w"."full_name" AS "worker_name"', $sql);
    // The old trap: passing 'wa.id AS id' to select() quoted it as ONE identifier.
    assertStringNotContainsString('id AS id"', $sql);
});

test('LK-D11: join aliases render AS and qualify refs exactly', function () {
    $pdo = new PDO('sqlite::memory:');
    $q = d11Projection(new QueryBuilder($pdo, 'worker_attendance', alias: 'wa'));
    [$sql, $bindings] = $q->toSql();

    assertStringContainsString('INNER JOIN "workers" AS "w" ON "wa"."worker_id" = "w"."id"', $sql);
    assertStringContainsString('INNER JOIN "worker_roles" AS "r" ON "w"."role_id" = "r"."id"', $sql);
    assertStringContainsString('LEFT JOIN "schools" AS "s" ON "wa"."school_id" = "s"."id"', $sql);
    assertStringContainsString('WHERE "wa"."work_date" = ?', $sql);
    assertSame(['2026-12-07'], $bindings);
});

test('LK-D11: identifier validator stays closed — free-space table name, bad aliases', function () {
    $pdo = new PDO('sqlite::memory:');

    // The original Fase-3 attempt keeps failing: a table name is one identifier.
    assertThrows(QueryException::class, fn () => new QueryBuilder($pdo, 'worker_attendance wa'));
    assertThrows(QueryException::class, fn () => new QueryBuilder($pdo, 'worker_attendance', alias: 'wa wa'));
    assertThrows(QueryException::class, fn () => new QueryBuilder($pdo, 'worker_attendance', alias: 'wa.id'));
    assertThrows(QueryException::class, fn () => (new QueryBuilder($pdo, 'worker_attendance'))->selectAs(['wa.id' => 'bad alias']));
    assertThrows(QueryException::class, fn () => (new QueryBuilder($pdo, 'worker_attendance'))->join('workers', 'id', '=', 'wid', alias: '"w"'));
    assertThrows(QueryException::class, fn () => (new QueryBuilder($pdo, 'worker_attendance'))->selectAs([]));
});

test('LK-D11: alias only affects SELECT FROM — update/delete keep the bare table', function () {
    $pdo = new PDO('sqlite::memory:');
    d11Fixtures($pdo);

    (new QueryBuilder($pdo, 'worker_attendance', alias: 'wa'))
        ->where('id', '=', 1) // bare ref: UPDATE has no FROM alias (LK-D11 scope = read projection)
        ->update(['daily_rate' => 80000]);
    $rate = (new QueryBuilder($pdo, 'worker_attendance'))->where('id', '=', 1)->first()['daily_rate'];
    assertSame(80000, $rate); // sqlite INTEGER column round-trips as int
});

test('LK-D11: MySqlGrammar variant quotes with backticks around table, alias, columns', function () {
    $pdo = new PDO('sqlite::memory:');
    $q = new QueryBuilder($pdo, 'worker_attendance', new MySqlGrammar(), 'wa');
    [$sql] = $q->selectAs(['wa.id' => 'id'])->join('workers', 'wa.worker_id', '=', 'w.id', alias: 'w')->toSql();
    assertStringContainsString('FROM `worker_attendance` AS `wa`', $sql);
    assertStringContainsString('`wa`.`id` AS `id`', $sql);
    assertStringContainsString('INNER JOIN `workers` AS `w` ON `wa`.`worker_id` = `w`.`id`', $sql);
});

// ── End-to-end on real SQLite (the TD-30 shape, back on the builder) ─────────

test('LK-D11: Fase-3 projection runs end-to-end with distinct result keys', function () {
    $pdo = new PDO('sqlite::memory:');
    d11Fixtures($pdo);

    $rows = d11Projection(new QueryBuilder($pdo, 'worker_attendance', alias: 'wa'))->get();

    assertCount(2, $rows);
    // "id" is the attendance id — not the worker id (both tables have "id";
    // FETCH_ASSOC used to keep only the last duplicate column).
    assertSame(1, $rows[0]['id']);
    assertSame('Bu Sari', $rows[0]['worker_name']);
    assertSame('ID-01', $rows[0]['role_code']);
    assertSame('SDN 1', $rows[0]['school_name']);
    // No raw join-column names leak: only the aliased result names exist.
    assertArrayNotHasKey('full_name', $rows[0]);
    assertArrayNotHasKey('name', $rows[0]);
    // LEFT JOIN null branch (worker 2 has no school).
    assertSame('Pak Budi', $rows[1]['worker_name']);
    assertSame(null, $rows[1]['school_name']);
    assertSame(50000, $rows[1]['daily_rate']);
});

test('LK-D11: count() and orderBy work on an aliased builder', function () {
    $pdo = new PDO('sqlite::memory:');
    d11Fixtures($pdo);

    $q = d11Projection(new QueryBuilder($pdo, 'worker_attendance', alias: 'wa'));
    assertSame(2, $q->count());
    assertSame(1, $q->where('wa.worker_id', '=', 2)->count());
});
