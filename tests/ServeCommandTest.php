<?php

declare(strict_types=1);

/**
 * Finding D4 — `lombokclarion serve` (and the dotfile rule of its router).
 *
 * Argument validation is pinned as units; the LAST test is a REAL end-to-end
 * smoke: a live `php -S` child serving the repo's own public/ through
 * bin/serve-router.php, requested over actual HTTP. The audit's lesson
 * (finding D16's methodology note) applies: unit tests never caught
 * "login works but the first page 500s" — only a real request does.
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use LombokClarion\Console\BuiltIn\ServeCommand;

/** temp project root with the public/ shape serve() requires */
function serve_root(): string
{
    $dir = sys_get_temp_dir() . '/lc-serve-' . bin2hex(random_bytes(6));
    mkdir($dir . '/public', 0777, true);
    file_put_contents($dir . '/public/index.php', "<?php echo 'stub-front-controller';\n");

    return $dir;
}

test('D4: unknown arguments are rejected with the usage line', function () {
    [$out, $err] = [fopen('php://memory', 'w+b'), fopen('php://memory', 'w+b')];

    $exit = (new ServeCommand(sys_get_temp_dir(), $out, $err))->run(['--watch']);

    rewind($err);
    assertSame(1, $exit);
    assertStringContainsString('Usage: serve', stream_get_contents($err));
    fclose($out);
    fclose($err);
});

test('D4: --port= must be a real port', function () {
    foreach (['0', '99999', 'abc'] as $bad) {
        [$out, $err] = [fopen('php://memory', 'w+b'), fopen('php://memory', 'w+b')];

        $exit = (new ServeCommand(sys_get_temp_dir(), $out, $err))->run(["--port=$bad"]);

        rewind($err);
        assertSame(1, $exit, "port \"$bad\" must be rejected");
        assertStringContainsString('--port=', stream_get_contents($err));
        fclose($out);
        fclose($err);
    }
});

test('D4: a root without public/index.php is refused with a named path', function () {
    [$out, $err] = [fopen('php://memory', 'w+b'), fopen('php://memory', 'w+b')];

    $root = sys_get_temp_dir() . '/lc-serve-empty-' . bin2hex(random_bytes(6));
    mkdir($root, 0777, true);

    $exit = (new ServeCommand($root, $out, $err))->run([]);

    rewind($err);
    assertSame(1, $exit);
    assertStringContainsString('public/index.php', stream_get_contents($err));
    fclose($out);
    fclose($err);
});

test('D4: E2E — a live serve child answers real HTTP, dotfiles 404, statics pass through', function () {
    $router = __DIR__ . '/../bin/serve-router.php';
    $docroot = __DIR__ . '/../public';

    if (!is_file($docroot . '/index.php')) {
        markTestSkipped('repo public/index.php missing');
    }

    // The suite runs under APP_ENV=testing; the child needs a local env that
    // passes the #44 guard. APP_KEY is a throwaway generated per run.
    // Save the four overrides so finally{} can restore them: without that,
    // APP_ENV=local leaked into every suite ordered after this file.
    $savedEnv = [
        'APP_ENV' => getenv('APP_ENV'),
        'APP_KEY' => getenv('APP_KEY'),
        'DB_DRIVER' => getenv('DB_DRIVER'),
        'DB_PATH' => getenv('DB_PATH'),
    ];
    putenv('APP_ENV=local');
    putenv('APP_KEY=' . bin2hex(random_bytes(32)));
    putenv('DB_DRIVER=sqlite');
    putenv('DB_PATH=:memory:');

    $port = 18000 + random_int(0, 2000);
    $process = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $docroot, $router],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );

    assertTrue(is_resource($process), 'php -S child must start');

    try {
        $context = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);

        // Poll until the child listens (first request can race the bind).
        // 40 × 150ms = 6s budget: windows-latest spawns and warms up php -S
        // several times slower than the ubuntu runners (process creation is
        // costlier there and first-touch AV scanning reads every file the
        // child opens). 3s was generous on Linux and too tight on Windows;
        // Linux still breaks out of the loop on the first successful poll.
        $home = false;
        for ($i = 0; $i < 40; $i++) {
            $home = @file_get_contents("http://127.0.0.1:$port/", false, $context);
            if ($home !== false) {
                break;
            }
            usleep(150_000);
        }

        assertTrue($home !== false, 'GET / must answer (server never came up)');
        assertStringContainsString('LombokClarion', (string) $home, 'the home page must render the framework chrome');

        // Dotfile rule: public/.htaccess exists after finding D1 — it must
        // never be streamed by the dev router.
        $dot = @file_get_contents("http://127.0.0.1:$port/.htaccess", false, $context);
        assertTrue($dot === false || !str_contains((string) $dot, 'RewriteEngine'), '/.htaccess must not leak its contents');

        // Static pass-through: the favicon is a real file under public/.
        $fav = @file_get_contents("http://127.0.0.1:$port/favicon.ico", false, $context);
        assertTrue($fav !== false && strlen((string) $fav) > 0, 'real files under public/ are served directly');
    } finally {
        proc_terminate($process);
        proc_close($process);

        // Restore the suite-wide env exactly as the runner set it, so the
        // production guards the remaining suites exercise see the same
        // environment the runner booted with.
        foreach ($savedEnv as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv("{$key}={$value}");
            }
        }
    }
});
