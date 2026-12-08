<?php

declare(strict_types=1);

/**
 * Finding LK-D09 (feedback round 3): audit:security CSRF findings need a
 * DECLARED exemption for token-API routes — a Bearer-authenticated route
 * has no ambient cookie credential, so CSRF has nothing to defend there.
 * Undeclared absence stays a finding; declared absence is silenced.
 */

use LombokClarion\Console\BuiltIn\AuditSecurityCommand;
use LombokClarion\Http\Middleware;
use LombokClarion\Http\Request;
use LombokClarion\Http\Response;
use LombokClarion\Routing\Router;

final class R3_FakeCsrf implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        return $next($request);
    }
}

final class R3_FakeAuth implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        return $next($request);
    }
}

final class R3_FakeHeaders implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        return $next($request);
    }
}

function r3_audit(Router $router, array $arguments = []): array
{
    $audit = new AuditSecurityCommand(
        $router,
        globalMiddleware: [R3_FakeHeaders::class],
        csrfMiddlewareClass: R3_FakeCsrf::class,
        securityHeadersMiddlewareClass: R3_FakeHeaders::class,
        authMiddlewareClass: R3_FakeAuth::class,
    );

    ob_start();
    $exit = $audit->run($arguments);
    $output = ob_get_clean();

    return [$exit, $output];
}

test('LK-D09: csrfExempt defaults to false and chains fluently like ->public(true)', function () {
    $router = new Router();

    $route = $router->post('/api/v1/auth/login', ['C', 'login'])
        ->csrfExempt(true);

    assertTrue($route->isCsrfExempt());
    assertFalse($route->isPublic(), 'auth-public and csrf-exempt are independent flags');
    assertFalse($router->post('/private', ['C', 'store'])->isCsrfExempt(), 'default stays false');
});

test('LK-D09: an UNdeclared token-API route without CSRF stays a finding — naming both declaration forms', function () {
    $router = new Router();

    // The project ERP scenario: POST /api/v1/auth/login authenticates by Bearer
    // exchange, but nobody declared WHY there is no CSRF middleware.
    $router->post('/api/v1/auth/login', ['C', 'login'], [new R3_FakeAuth()]);

    [$exit, $output] = r3_audit($router);

    assertSame(1, $exit, 'undeclared CSRF absence is a FINDING, not a warning');
    assertStringContainsString('missing ' . R3_FakeCsrf::class, $output);
    assertStringContainsString('->csrfExempt(true)', $output);
    assertStringContainsString('--csrf-exempt=POST:/api/v1/auth/login', $output);
});

test('LK-D09: inline ->csrfExempt(true) silences the finding for the project ERP token-API pair', function () {
    $router = new Router();

    // Exactly the two advisories project ERP carried as TD-20 — token-API routes
    // are both csrfExempt AND declared public (Bearer exchange, no session
    // form), the way project ERP actually ships them (feedback §5, LK-D06+D09).
    $router->post('/api/v1/auth/login', ['C', 'login'])
        ->csrfExempt(true)
        ->public(true);
    $router->post('/api/v1/auth/logout', ['C', 'logout'])
        ->csrfExempt(true)
        ->public(true);

    // A session-form route KEEPS its CSRF middleware — untouched behaviour.
    $router->post('/widgets', ['C', 'store'], [new R3_FakeCsrf(), new R3_FakeAuth()]);

    [$exit, $output] = r3_audit($router);

    assertSame(0, $exit);
    assertStringNotContainsString('/api/v1/auth/login', $output);
    assertStringNotContainsString('/api/v1/auth/logout', $output);
    assertStringNotContainsString('missing', $output);
});

test('LK-D09: the CLI --csrf-exempt= flag silences the same finding (one-off override)', function () {
    $router = new Router();

    $router->post('/api/v1/auth/login', ['C', 'login']);

    [$exit, $output] = r3_audit($router, ['--csrf-exempt=POST:/api/v1/auth/login']);

    assertSame(0, $exit);
    assertStringNotContainsString('missing', $output);
});

test('LK-D09: the exemption is scoped to CSRF — an undeclared AUTH gap still warns on the same route', function () {
    $router = new Router();

    $router->post('/api/v1/auth/login', ['C', 'login'])
        ->csrfExempt(true); // declared CSRF-exempt, but no Authenticate middleware and no ->public(true)

    [, $output] = r3_audit($router);

    assertStringContainsString('mutates state', $output, 'csrfExempt must NOT mute the auth warning');
    assertStringContainsString('->public(true)', $output);
});
