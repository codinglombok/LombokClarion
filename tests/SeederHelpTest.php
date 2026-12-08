<?php

declare(strict_types=1);

/**
 * Findings D15 / D5 — `seed --help` lists the registered seeders with their
 * one-line descriptions (read STATICALLY, no database), and the seeder
 * contract carries those descriptions.
 */

use LombokClarion\Console\BuiltIn\SeedCommand;
use LombokClarion\Persistence\ConnectionConfig;
use LombokClarion\Persistence\ConnectionManager;
use LombokClarion\Persistence\SeedContext;
use LombokClarion\Persistence\Seeder;

final class Help_ManifestSeeder implements Seeder
{
    public static function description(): string
    {
        return 'Inserts a deterministic demo row (shown by seed --help).';
    }

    public function seed(SeedContext $context): void
    {
        $context->table('help_seed')->insert(['id' => $context->factory()->id()]);
    }
}

function help_manager(): ConnectionManager
{
    return new ConnectionManager([
        'default' => ConnectionConfig::dsn('sqlite', 'sqlite::memory:'),
    ]);
}

test('D15: Seeder::description is part of the contract and reads statically', function () {
    assertSame(
        'Inserts a deterministic demo row (shown by seed --help).',
        Help_ManifestSeeder::description()
    );
});

test('D15: seed --help lists every manifest seeder with its description (no DB needed)', function () {
    ob_start();

    $exit = (new SeedCommand(help_manager(), [Help_ManifestSeeder::class]))->run(['--help']);

    $output = ob_get_clean();

    assertSame(0, $exit);
    assertStringContainsString('Usage: seed', $output);
    assertStringContainsString('Help_ManifestSeeder — Inserts a deterministic demo row', $output);
    assertStringContainsString('bootstrap/seeders.php', $output);
    assertStringContainsString('--seed=N', $output);
});

test('D15: seed --help with an empty manifest says so instead of printing nothing', function () {
    ob_start();

    $exit = (new SeedCommand(help_manager(), []))->run(['--help']);

    $output = ob_get_clean();

    assertSame(0, $exit);
    assertStringContainsString('(none', $output);
});

test('D5/D6: a successful user:create prints the next step (pin at the seeder level is in UserCreate tests)', function () {
    // The next-step chain (D6) is printed by migrate/seed/user:create. The
    // seed path is the one testable without a server, so pin the CHAIN here:
    // a real seeding run also names the next step.
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // The seeders bookkeeping table is created by SeederRunner itself —
    // the run must work with NOTHING prepared but the seeder's own table.
    $pdo->exec('CREATE TABLE help_seed (id VARCHAR(32) PRIMARY KEY)');

    $manager = new ConnectionManager([
        'default' => ConnectionConfig::provided('sqlite', $pdo),
    ]);

    ob_start();
    $exit = (new SeedCommand($manager, [Help_ManifestSeeder::class]))->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit);
    assertStringContainsString('Seeded: Help_ManifestSeeder', $output);
    assertStringContainsString('Factory seed: 1', $output);
    assertStringContainsString('Next: lombokclarion optimize', $output);
});
