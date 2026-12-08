<?php

declare(strict_types=1);

namespace LombokClarion\Security;

use LombokClarion\Container\ContainerLocator;
use LombokClarion\Http\Middleware;
use LombokClarion\Http\Request;
use LombokClarion\Http\Response;
use RuntimeException;

/**
 * Finding LK-D03 — instance middleware that carries SCALARS at boot and
 * resolves SERVICES per request, in one line:
 *
 *   $router->post('/audit', [AuditController::class, 'index'], [
 *       new LazyMiddleware(Authorize::class, ['permission' => 'audit.read']),
 *   ])
 *
 * THE FOOTGUN IT REMOVES. `Authorize` needs AuthManager (a service) AND the
 * permission string (a scalar). Building it as `new Authorize($auth, 'x')`
 * at routes.php build time captures the container AND the boot-time
 * AuthManager — on a persistent runtime (Swoole) that instance carries the
 * FIRST request's RequestContext forever: a subtle cross-request auth bug
 * the audit trail already documents (finding #41). The safe documented
 * pattern — class-string middleware, resolved per request by the Kernel —
 * cannot carry the scalar. Developers were left choosing between the two
 * failure shapes.
 *
 * THIS closes the gap: scalars are baked in at boot (visible in routes.php,
 * greppable), services resolve at request time via ContainerLocator
 * (installed by Kernel::handle() for THIS request). Constructor arguments
 * match by NAME first, then positionally; class-typed parameters the caller
 * did not supply come from the container.
 */
final class LazyMiddleware implements Middleware
{
    /**
     * @param class-string $class middleware class to resolve per request
     * @param array<int|string, mixed> $parameters scalar/config parameters,
     *        keyed by constructor parameter NAME (preferred) or position
     */
    public function __construct(
        private readonly string $class,
        private readonly array $parameters = [],
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $container = ContainerLocator::current();

        if ($container === null) {
            throw new RuntimeException(
                'LazyMiddleware resolved outside a request (no container installed). '
                . 'LazyMiddleware must run inside Kernel::handle() — it cannot be invoked standalone.'
            );
        }

        if (!class_exists($this->class)) {
            throw new RuntimeException("LazyMiddleware: class \"{$this->class}\" does not exist.");
        }

        $reflection = new \ReflectionClass($this->class);
        $constructor = $reflection->getConstructor();
        $args = [];

        foreach ($constructor?->getParameters() ?? [] as $index => $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $this->parameters)) {
                $args[] = $this->parameters[$name];
                continue;
            }

            if (array_key_exists($index, $this->parameters)) {
                $args[] = $this->parameters[$index];
                continue;
            }

            $type = $parameter->getType();

            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $args[] = $container->get($type->getName());
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $args[] = $parameter->getDefaultValue();
                continue;
            }

            throw new RuntimeException(sprintf(
                'LazyMiddleware cannot build "%s": constructor parameter "$%s" was not supplied '
                . '(pass it by name: new LazyMiddleware(%s::class, [\'%s\' => ...])).',
                $this->class,
                $name,
                $this->class,
                $name
            ));
        }

        /** @var Middleware $middleware */
        $middleware = $reflection->newInstanceArgs($args);

        return $middleware->handle($request, $next);
    }
}
