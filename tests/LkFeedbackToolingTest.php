<?php

declare(strict_types=1);

/**
 * Findings LK-D01 / LK-D02 / LK-D04 — tooling & DX responses to the
 * project ERP feedback.
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use LombokClarion\Console\BuiltIn\MakeMigrationCommand;
use LombokClarion\Console\BuiltIn\MakeSeederCommand;
use LombokClarion\View\ViewEngine;

function lk_streams(): array
{
    return [fopen('php://memory', 'w+b'), fopen('php://memory', 'w+b')];
}

function lk_read($stream): string
{
    rewind($stream);
    $content = stream_get_contents($stream);
    fclose($stream);

    return $content === false ? '' : $content;
}

// ── LK-D02: make:* targets ──────────────────────────────────────────────────

test('LK-D02: make:migration --target= writes into the module dir with the module namespace', function () {
    $root = sys_get_temp_dir() . '/lk-make-' . bin2hex(random_bytes(6));
    $moduleDir = $root . '/src/MasterData/Infrastructure/Migrations';
    mkdir($moduleDir, 0777, true);

    $command = new MakeMigrationCommand(
        $root . '/app/Infrastructure/Persistence/Migrations',
        'App\\Infrastructure\\Persistence\\Migrations',
        targets: [
            'MasterData' => ['dir' => $moduleDir, 'namespace' => 'Acme\\MasterData\\Infrastructure\\Migrations'],
        ],
    );

    [$out, $err] = lk_streams();

    ob_start();
    $exit = $command->run(['CreateInvoicesTable', '--target=MasterData']);
    $output = ob_get_clean();

    assertSame(0, $exit, $output);
    assertTrue(is_file($moduleDir . '/CreateInvoicesTable.php'));

    $source = (string) file_get_contents($moduleDir . '/CreateInvoicesTable.php');
    assertStringContainsString('namespace Acme\\MasterData\\Infrastructure\\Migrations;', $source);
    assertStringContainsString('implements Migration', $source);
});

test('LK-D02: make:migration --dir + --namespace inline pair works (relative dir resolved from cwd)', function () {
    $root = sys_get_temp_dir() . '/lk-make-' . bin2hex(random_bytes(6));
    $moduleDir = $root . '/src/Identity/Infrastructure/Migrations';
    mkdir($moduleDir, 0777, true);

    $command = new MakeMigrationCommand(
        $root . '/app/Infrastructure/Persistence/Migrations',
        'App\\Infrastructure\\Persistence\\Migrations',
    );

    $cwd = getcwd();
    chdir($moduleDir);

    try {
        ob_start();
        $exit = $command->run([
            'CreateSessionsTable',
            '--dir=.',
            '--namespace=Acme\\Identity\\Infrastructure\\Migrations',
        ]);
        $output = ob_get_clean();
    } finally {
        chdir($cwd);
    }

    assertSame(0, $exit, $output);
    $source = (string) file_get_contents($moduleDir . '/CreateSessionsTable.php');
    assertStringContainsString('namespace Acme\\Identity\\Infrastructure\\Migrations;', $source);
});

test('LK-D02: a LONE --dir (or --namespace) is an error, never a guess', function () {
    $root = sys_get_temp_dir() . '/lk-make-' . bin2hex(random_bytes(6));
    mkdir($root . '/app/Infrastructure/Persistence/Migrations', 0777, true);

    $command = new MakeMigrationCommand($root . '/app/Infrastructure/Persistence/Migrations', 'App\\...');

    ob_start();
    $exit = $command->run(['CreateThing', '--dir=somewhere']);
    ob_end_clean();

    assertSame(1, $exit);
});

test('LK-D02: unknown --target lists the configured ones', function () {
    $command = new MakeMigrationCommand('/tmp', 'App\\...', targets: [
        'MasterData' => ['dir' => '/tmp', 'namespace' => 'X'],
    ]);

    ob_start();
    $exit = $command->run(['CreateThing', '--target=Nope']);
    ob_end_clean();

    assertSame(1, $exit);
});

test('LK-D02: make:seeder --target= works identically', function () {
    $root = sys_get_temp_dir() . '/lk-make-' . bin2hex(random_bytes(6));
    $moduleDir = $root . '/src/MasterData/Infrastructure/Seeders';
    mkdir($moduleDir, 0777, true);

    $command = new MakeSeederCommand(
        $root . '/app/Infrastructure/Persistence/Seeders',
        'App\\Infrastructure\\Persistence\\Seeders',
        targets: [
            'MasterData' => ['dir' => $moduleDir, 'namespace' => 'Acme\\MasterData\\Infrastructure\\Seeders'],
        ],
    );

    ob_start();
    $exit = $command->run(['SeedInvoices', '--table=invoices', '--target=MasterData']);
    $output = ob_get_clean();

    assertSame(0, $exit, $output);
    $source = (string) file_get_contents($moduleDir . '/SeedInvoices.php');
    assertStringContainsString('namespace Acme\\MasterData\\Infrastructure\\Seeders;', $source);
    assertStringContainsString('implements Seeder', $source);
    assertStringContainsString('public static function description()', $source);
});

// ── LK-D04: template suffix ─────────────────────────────────────────────────

test('LK-D04: ViewEngine default suffix stays .lc.php (non-breaking)', function () {
    $root = sys_get_temp_dir() . '/lk-view-' . bin2hex(random_bytes(6));
    mkdir($root . '/views', 0777, true);
    mkdir($root . '/cache', 0777, true);
    file_put_contents($root . '/views/hello.lc.php', 'LC:{{ "a" }}');

    $engine = new ViewEngine($root . '/views', $root . '/cache');

    assertSame('LC:a', $engine->render('hello'));
});

test('LK-D04: an app can pick its own suffix (.view.php) without forking the engine', function () {
    $root = sys_get_temp_dir() . '/lk-view-' . bin2hex(random_bytes(6));
    mkdir($root . '/views', 0777, true);
    mkdir($root . '/cache', 0777, true);
    file_put_contents($root . '/views/hi.view.php', 'VIEW:{{ "b" }}');

    $engine = new ViewEngine($root . '/views', $root . '/cache', templateSuffix: '.view.php');

    assertSame('VIEW:b', $engine->render('hi'));
});

// ── LK-D01: autoload.app.php ────────────────────────────────────────────────

test('LK-D01: autoload.php picks up app namespaces from autoload.app.php (no framework file edit)', function () {
    $fixtureDir = sys_get_temp_dir() . '/lk-appmap-' . bin2hex(random_bytes(6));
    mkdir($fixtureDir . '/Deep', 0777, true);
    file_put_contents($fixtureDir . '/Deep/Marker.php', "<?php\nnamespace Acme\\Probe\\Deep;\nfinal class Marker {}\n");

    $appMapPath = dirname(__DIR__) . '/autoload.app.php';
    file_put_contents($appMapPath, "<?php return ['Acme\\\\Probe\\\\' => " . var_export($fixtureDir, true) . "];\n");

    try {
        require_once dirname(__DIR__) . '/autoload.php';
        assertTrue(class_exists('Acme\\Probe\\Deep\\Marker'), 'the app namespace must autoload through the shim');
    } finally {
        @unlink($appMapPath);
    }

    assertFalse(class_exists('Acme\\Probe\\Deep\\NeverLoaded', false));
});
