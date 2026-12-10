<?php

declare(strict_types=1);

namespace Tests;

use LombokClarion\Container\Container;
use LombokClarion\Http\Request;
use LombokClarion\Http\Response;
use LombokClarion\Routing\Kernel;
use LombokClarion\Routing\Router;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * LK-D14 (ERP Fase 7 Impor Excel & Cut-over, 2026-12-07) — the controller
 * invocation contract and Request member access were undocumented and
 * unarmed. Two traps hit the Import module:
 *
 *  1. `store(Request $request, string $template)` — the convention of other
 *     frameworks — died at HTTP as a raw ArgumentCountError ("Too few
 *     arguments … 1 passed … exactly 2 expected") that names neither the
 *     contract nor the fix; unit tests stayed green because they call the
 *     handler directly. The real contract: controllers are invoked with the
 *     Request ONLY; route placeholders arrive via $request->attribute().
 *  2. `$request->ip` (property) emitted a PHP Warning — which with
 *     display_errors=On prints INTO the response body before the JSON —
 *     because ip() is a method and $attributes is private.
 *
 * The fix: Kernel::dispatch reflects the controller method and fails with
 * the contract + the exact attribute() call; Request::__get keeps `ip`
 * working as a compat shim and turns every other unknown property into a
 * loud LogicException naming the real methods.
 */
final class ImportControllerFixture
{
    /** The broken signature — ERP Fase 7's exact trap. */
    public function store(Request $request, string $template): Response
    {
        return Response::json(['template' => $template]);
    }

    /** First parameter is not the Request at all. */
    public function wrongFirstParam(string $template): Response
    {
        return Response::text($template);
    }

    /** Optional extra parameters are satisfied by the single-arg call. */
    public function show(Request $request, string $mode = 'full'): Response
    {
        return Response::json(['id' => $request->attribute('id'), 'mode' => $mode]);
    }

    /** The contract, written correctly. */
    public function rows(Request $request): Response
    {
        return Response::json(['id' => $request->attribute('id')]);
    }
}

final class LkFeedbackD14Test extends TestCase
{
    private function kernel(): Kernel
    {
        $container = new Container();
        $container->bind(ImportControllerFixture::class, ImportControllerFixture::class);

        $router = new Router();
        $router->post('/imports/{template}', [ImportControllerFixture::class, 'store']);
        $router->put('/imports/{template}', [ImportControllerFixture::class, 'wrongFirstParam']);
        $router->get('/imports/{id:int}', [ImportControllerFixture::class, 'show']);
        $router->get('/rows/{id:int}', [ImportControllerFixture::class, 'rows']);

        return new Kernel($container, $router);
    }

    public function testTwoArgControllerFailsWithAttributeHintInsteadOfRawFatal(): void
    {
        $e = null;
        try {
            $this->kernel()->handle(new Request('POST', '/imports/latihan'));
        } catch (\Throwable $caught) {
            $e = $caught;
        }

        $this->assertNotNull($e, 'the broken signature must not silently dispatch');
        $this->assertTrue(
            $e::class !== \ArgumentCountError::class,
            'the raw PHP fatal must never surface — got: ' . $e::class,
        );
        $this->assertSame(RuntimeException::class, $e::class);
        $this->assertStringContainsString("attribute('template')", $e->getMessage());
        $this->assertStringContainsString('$request ONLY', $e->getMessage());
        $this->assertStringContainsString('POST /imports/{template}', $e->getMessage());
        $this->assertStringContainsString('HOW-TO.md', $e->getMessage());
    }

    public function testFirstParamNotRequestIsFlaggedToo(): void
    {
        $e = null;
        try {
            $this->kernel()->handle(new Request('PUT', '/imports/latihan'));
        } catch (\Throwable $caught) {
            $e = $caught;
        }

        $this->assertSame(RuntimeException::class, $e::class);
        $this->assertStringContainsString('$template', $e->getMessage());
    }

    public function testOptionalSecondParamStillDispatches(): void
    {
        $response = $this->kernel()->handle(new Request('GET', '/imports/42'));

        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('"id":42', $response->body);
        $this->assertStringContainsString('"mode":"full"', $response->body);
    }

    public function testIntPlaceholderCastsAndNarrows(): void
    {
        $response = $this->kernel()->handle(new Request('GET', '/rows/7'));
        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('"id":7', $response->body);

        $response = $this->kernel()->handle(new Request('GET', '/rows/abc'));
        $this->assertSame(404, $response->status, '{id:int} narrows the match — "abc" is a 404, not a controller call');
    }

    public function testIpPropertyShimReturnsWhatIpMethodReturns(): void
    {
        $request = new Request('GET', '/', remoteAddr: '10.1.2.3');

        $this->assertSame('10.1.2.3', $request->ip);
        $this->assertSame($request->ip(), $request->ip);
        $this->assertNull((new Request('GET', '/'))->ip);
    }

    public function testUnknownPropertyIsLoudLogicExceptionNamingTheMethods(): void
    {
        $request = new Request('GET', '/');

        $e = null;
        try {
            /** @noinspection PhpUndefinedFieldInspection — the point of the test */
            $x = $request->attributes;
        } catch (\Throwable $caught) {
            $e = $caught;
        }

        $this->assertInstanceOf(\LogicException::class, $e);
        $this->assertStringContainsString('$attributes', $e->getMessage());
        $this->assertStringContainsString('attribute()', $e->getMessage());
        $this->assertStringContainsString('HOW-TO.md', $e->getMessage());

        $e = null;
        try {
            /** @noinspection PhpUndefinedFieldInspection */
            $x = $request->post;
        } catch (\Throwable $caught) {
            $e = $caught;
        }

        $this->assertInstanceOf(\LogicException::class, $e);
        $this->assertStringContainsString('$post', $e->getMessage());
        $this->assertStringContainsString('input()', $e->getMessage());
    }

    public function testPublicReadonlyMembersStayDirectlyAccessible(): void
    {
        $request = new Request('GET', '/x', query: ['a' => '1'], remoteAddr: '10.0.0.9');

        $this->assertSame('GET', $request->method);
        $this->assertSame('/x', $request->path);
        $this->assertSame(['a' => '1'], $request->query);
        $this->assertSame('10.0.0.9', $request->remoteAddr);
        $this->assertSame([], $request->body);
    }
}
