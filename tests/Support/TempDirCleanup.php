<?php

declare(strict_types=1);

/**
 * Shared helper for flat test suites that create SQLite temp databases.
 *
 * WHY THIS EXISTS — observed on Laragon / Windows (php_errors.log, 2026-11-28):
 * teardown did `unlink($dir/*.sqlite)` while the PDO handles were still alive
 * (cached inside ConnectionManager or held in a local). On Linux an open file
 * unlinks fine; on Windows the OS lock makes unlink fail with
 * "Resource temporarily unavailable", the temp dir survives, and every such
 * test spams warnings. The fix is not suppression — it is releasing the
 * connections FIRST, then deleting with a short retry that absorbs secondary
 * holders (a real-time antivirus scanner momentarily reading a fresh .sqlite
 * is a normal Windows event, and the file is in the OS temp dir anyway).
 *
 * Use:
 *   close_sqlite_dir($dir, $manager);            // drop cached PDO handles
 *   close_sqlite_dir($dir, $pdo, $pdo2);         // drop direct handles
 *   close_sqlite_dir($dir);                       // dir only, no known holders
 *
 * Leftover temp dirs are reported on STDERR, never a test failure: the suite
 * must stay green on filesystems where deletion is merely delayed.
 */
function close_sqlite_dir(string $dir, mixed &...$holders): void
{
    foreach ($holders as &$holder) {
        $holder = null;
    }
    unset($holder);

    // Cached PDOs inside managers/tenancy wrappers have no close() by design
    // (connections are cached per connection-name); dropping the last
    // reference destructs them. collect_cycles() handles the cyclic case.
    gc_collect_cycles();

    if (!is_dir($dir)) {
        return;
    }

    $files = glob($dir . '/*') ?: [];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $remaining = [];

        foreach ($files as $file) {
            if (is_file($file) && !@unlink($file)) {
                $remaining[] = basename($file);
            }
        }

        if ($remaining === [] && @rmdir($dir)) {
            return;
        }

        usleep(100_000); // 100 ms; total wait ≤ ~0.5 s per dir
        gc_collect_cycles();
    }

    fwrite(STDERR, "NOTE: temp dir could not be fully removed (a file is still held open, "
        . "e.g. by an antivirus scanner): {$dir}\n");
}
