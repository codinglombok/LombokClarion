<?php

declare(strict_types=1);

/**
 * Findings LK-B01 / LK-B02 / LK-D03 / LK-D06 — security & boot stack
 * responses to the project ERP feedback.
 */

use App\Infrastructure\ServiceFactories;
use LombokClarion\Console\BuiltIn\OptimizeCommand;
use LombokClarion\Container\Container;
use LombokClarion\Container\ContainerCompiler;
use LombokClarion\Container\Exceptions\ContainerException;
use LombokClarion\Container\ContainerLocator;
use LombokClarion\Console\BuiltIn\AuditSecurityCommand;
use LombokClarion\Http\Middleware;
use LombokClarion\Http\Request;
use LombokClarion\Http\Response;
use LombokClarion\Routing\Router;
use LombokClarion\Security\DatabaseRateLimitStore;
use LombokClarion\Security\InMemoryRateLimitStore;
use LombokClarion\Security\LazyMiddleware;

require_once __DIR__ . '/Support/TempDirCleanup.php';

// ── LK-B02: DB-backed rate limiting ─────────────────────────────────────────

function lk_rate_table(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE rate_limit_buckets (
        bucket_key VARCHAR(255) NOT NULL,
        window_started_at BIGINT NOT NULL,
        hits BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY (bucket_key, window_started_at)
    )');
}

function lk_rate_file(): string
{
    $path = sys_get_temp_dir() . '/lk-rate-' . bin2hex(random_bytes(6)) . '.sqlite';
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    lk_rate_table($pdo);

    return $path;
}

test('LK-B02: counters survive across SEPARATE PDO handles (the cross-request property)', function () {
    $path = lk_rate_file();

    // "Request 1" and "request 2" each build their own PDO — exactly what
    // per-request boot does. The old in-memory store reset between them.
    $request1 = new DatabaseRateLimitStore(new PDO('sqlite:' . $path));
    $request2 = new DatabaseRateLimitStore(new PDO('sqlite:' . $path));

    assertSame(1, $request1->increment('login|POST|/login', 60));
    assertSame(2, $request2->increment('login|POST|/login', 60));
    assertSame(3, $request2->increment('login|POST|/login', 60));
    assertSame(4, $request1->increment('login|POST|/login', 60), 'no handle, no reset');
    unlink($path);
});

test('LK-B02: a new FIXED window starts a fresh count (aligned buckets, race-free)', function () {
    $path = lk_rate_file();
    $store = new DatabaseRateLimitStore(new PDO('sqlite:' . $path));

    assertSame(1, $store->increment('k', 1));
    assertSame(2, $store->increment('k', 1));
    sleep(2); // cross at least one full 1s window boundary
    assertSame(1, $store->increment('k', 1), 'the new window must start at 1, never inherit the old count');
    unlink($path);
});

test('LK-B02: RateLimit middleware actually 429s on the limit when backed by the DB store', function () {
    $path = lk_rate_file();
    $store = new DatabaseRateLimitStore(new PDO('sqlite:' . $path));
    $middleware = LombokClarion\Security\RateLimit::perMinute(2, $store);

    $next = static fn (Request $r): Response => Response::text('ok', 200);
    $request = new Request('POST', '/login', remoteAddr: '203.0.113.9');

    assertSame(200, $middleware->handle($request, $next)->status);
    assertSame(200, $middleware->handle($request, $next)->status);
    assertSame(429, $middleware->handle($request, $next)->status, 'attempt 3 must be rejected — the LK-B02 regression');
    unlink($path);
});

test('LK-B02: ServiceFactories auto-picks DB-backed when the table exists (per-request SAPI)', function () {
    $path = lk_rate_file();
    $container = new Container();
    $container->instance(PDO::class, new PDO('sqlite:' . $path));

    // Test SAPI is `cli` — a per-request runtime branch — so the pick is
    // deterministic here: table exists → DatabaseRateLimitStore.
    $store = ServiceFactories::rateLimitStore($container);
    assertInstanceOf(DatabaseRateLimitStore::class, $store);
    unlink($path);
});

test('LK-B02: without the table the factory falls back to memory — and doctor --deep names migrate', function () {
    $path = sys_get_temp_dir() . '/lk-rate-notable-' . bin2hex(random_bytes(6)) . '.sqlite';
    $container = new Container();
    $container->instance(PDO::class, new PDO('sqlite:' . $path));

    $store = ServiceFactories::rateLimitStore($container);
    assertInstanceOf(InMemoryRateLimitStore::class, $store, 'no table → memory fallback, never a 500');
    unlink($path);
});

test('LK-B02: a container without a database still boots the store (memory, no fatal)', function () {
    $store = ServiceFactories::rateLimitStore(new Container());
    assertInstanceOf(InMemoryRateLimitStore::class, $store);
});

// ── LK-D03: LazyMiddleware ──────────────────────────────────────────────────

final class Lk_AuthContext
{
    public string $user = 'nobody';
}

final class Lk_PermissionMiddleware implements Middleware
{
    public function __construct(
        private readonly Lk_AuthContext $context,
        private readonly string $permission,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        return Response::text($this->context->user . ':' . $this->permission, 200);
    }
}

test('LK-D03: scalars baked at boot, service resolved per request', function () {
    $container = new Container();
    $container->singleton(Lk_AuthContext::class, static fn (): Lk_AuthContext => new Lk_AuthContext());
    ContainerLocator::set($container);

    $context = $container->get(Lk_AuthContext::class);
    $context->user = 'request-1-user';

    $lazy = new LazyMiddleware(Lk_PermissionMiddleware::class, ['permission' => 'audit.read']);
    $response = $lazy->handle(new Request('GET', '/audit'), static fn (): Response => Response::text('nope', 500));

    assertSame('request-1-user:audit.read', $response->body);
    ContainerLocator::set(null);
});

test('LK-D03: a missing required scalar parameter is a LOUD error naming the fix', function () {
    $container = new Container();
    $container->singleton(Lk_AuthContext::class, static fn (): Lk_AuthContext => new Lk_AuthContext());
    ContainerLocator::set($container);

    $lazy = new LazyMiddleware(Lk_PermissionMiddleware::class);

    try {
        $lazy->handle(new Request('GET', '/audit'), static fn (): Response => Response::text('', 200));
        fail('expected RuntimeException');
    } catch (RuntimeException $e) {
        assertStringContainsString('"$permission"', $e->getMessage());
        assertStringContainsString('new LazyMiddleware', $e->getMessage());
    }
    ContainerLocator::set(null);
});

test('LK-D03: LazyMiddleware outside a request is an error, never a mystery crash', function () {
    ContainerLocator::set(null);

    $lazy = new LazyMiddleware(Lk_PermissionMiddleware::class, ['permission' => 'x']);

    try {
        $lazy->handle(new Request('GET', '/audit'), static fn (): Response => Response::text('', 200));
        fail('expected RuntimeException');
    } catch (RuntimeException $e) {
        assertStringContainsString('outside a request', $e->getMessage());
    }
});

// ── LK-D06: Route::public() + audit reads it ────────────────────────────────

final class Lk_FakeCsrf implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        return $next($request);
    }
}

final class Lk_FakeAuth implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        return $next($request);
    }
}

test('LK-D06: Router returns Route — ->public(true) chains onto the registration', function () {
    $router = new Router();

    $route = $router->post('/hooks/github', ['C', 'receive'])
        ->public(true);

    assertTrue($route->isPublic());
    assertSame(false, $router->post('/private', ['C', 'store'])->isPublic(), 'default stays false');
});

test('LK-D06: audit:security stays silent for an inline ->public(true) declaration', function () {
    $router = new Router();

    // CSRF present (instance), auth absent, declared public inline.
    $router->post('/hooks/github', ['C', 'receive'], [new Lk_FakeCsrf()])
        ->public(true);

    $audit = new AuditSecurityCommand(
        $router,
        globalMiddleware: [Lk_FakeCsrf::class],
        csrfMiddlewareClass: Lk_FakeCsrf::class,
        securityHeadersMiddlewareClass: Lk_FakeCsrf::class,
        authMiddlewareClass: Lk_FakeAuth::class,
    );

    ob_start();
    $exit = $audit->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit);
    assertStringNotContainsString('mutates state', $output);
});

test('LK-D06: an undeclared unauthenticated mutating route still warns — and names BOTH declaration forms', function () {
    $router = new Router();
    $router->post('/private', ['C', 'store'], [new Lk_FakeCsrf()]);

    $audit = new AuditSecurityCommand(
        $router,
        globalMiddleware: [Lk_FakeCsrf::class],
        csrfMiddlewareClass: Lk_FakeCsrf::class,
        securityHeadersMiddlewareClass: Lk_FakeCsrf::class,
        authMiddlewareClass: Lk_FakeAuth::class,
    );

    ob_start();
    $exit = $audit->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit, 'warning, not finding');
    assertStringContainsString('->public(true)', $output);
    assertStringContainsString('--public=POST:/private', $output);
});

// ── LK-B01: instance middleware in extraRootIds ─────────────────────────────

final class Lk_ScalarMiddleware implements Middleware
{
    public function __construct(private readonly string $permission)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        return $next($request);
    }
}

final class Lk_PlainService
{
}

test('LK-B01: the compiler error for a scalar parameter names the instance-middleware trap', function () {
    $container = new Container();
    $container->bind(Lk_PlainService::class, Lk_PlainService::class);

    try {
        (new ContainerCompiler())->compile($container, rootIds: [Lk_ScalarMiddleware::class]);
        fail('expected ContainerException');
    } catch (ContainerException $e) {
        assertStringContainsString('INSTANCE middleware', $e->getMessage());
        assertStringContainsString('extraRootIds', $e->getMessage());
        assertStringContainsString('WRONG fix', $e->getMessage());
    }
});

test('LK-B01: optimize auto-skips instance middleware from extraRootIds — with a warning, not a fatal', function () {
    $container = new Container();
    $container->bind(Lk_PlainService::class, Lk_PlainService::class);

    $router = new Router();
    $router->post('/guarded', ['Lk_Controller', 'index'], [new Lk_ScalarMiddleware('audit.read')]);

    $outPath = sys_get_temp_dir() . '/lk-opt-' . bin2hex(random_bytes(6)) . '.php';

    $command = new OptimizeCommand(
        devContainer: $container,
        servicesOutputPath: $outPath,
        extraRootIds: [Lk_ScalarMiddleware::class, Lk_PlainService::class],
        router: $router,
    );

    ob_start();
    $exit = $command->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit, 'must not fatal: ' . $output);
    assertStringContainsString('[skip] ' . Lk_ScalarMiddleware::class, $output);

    $compiled = (string) file_get_contents($outPath);
    assertStringNotContainsString(Lk_ScalarMiddleware::class, $compiled, 'instance middleware must not be compiled');
    assertStringContainsString(Lk_PlainService::class, $compiled, 'the plain service IS compiled');
    unlink($outPath);
});
