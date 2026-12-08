<?php

declare(strict_types=1);

/**
 * Finding LK-D10 (feedback round 4): the compiled container only knows what
 * `optimize` compiled, while dev boot autowires concrete classes — so a
 * CommandBus/QueryBus handler registered ONLY on the bus worked in dev and
 * threw NotFoundException in production. Locks in the three-part fix:
 * bus handler registrations become compile roots automatically, the
 * compiled-boot NotFoundException for CONCRETE classes names the real
 * fixes, and `optimize` reports dev/compiled parity instead of silence.
 */

use LombokClarion\Bus\CommandBus;
use LombokClarion\Bus\QueryBus;
use LombokClarion\Container\CompiledContainer;
use LombokClarion\Container\Container;
use LombokClarion\Container\ContainerInterface;
use LombokClarion\Console\BuiltIn\OptimizeCommand;

interface R4_UnboundInterface
{
}

final class R4_Dep
{
}

final class R4_HiddenDep
{
}

final class R4_Handler
{
    public function __construct(public readonly R4_Dep $dep)
    {
    }
}

final class R4_QueryHandler
{
    public function __construct(public readonly R4_Dep $dep)
    {
    }
}

final class R4_NeverCompiled
{
    public function __construct(public readonly R4_Dep $dep)
    {
    }
}

final class R4_Command
{
}

final class R4_Query
{
}

final class R4_Factories
{
    public static function commandBus(ContainerInterface $c): CommandBus
    {
        $bus = new CommandBus($c);
        $bus->register(R4_Command::class, R4_Handler::class);

        return $bus;
    }

    public static function queryBus(ContainerInterface $c): QueryBus
    {
        $bus = new QueryBus($c);
        $bus->register(R4_Query::class, R4_QueryHandler::class);

        return $bus;
    }

    /**
     * The compiler cannot see inside factory bodies (documented limitation):
     * this factory pulls an unbound concrete class the dev container
     * autowires happily — optimize used to stay silent about it.
     */
    public static function serviceWithHiddenDep(ContainerInterface $c): R4_HiddenDepHolder
    {
        return new R4_HiddenDepHolder($c->get(R4_HiddenDep::class));
    }
}

final class R4_HiddenDepHolder
{
    public function __construct(public readonly R4_HiddenDep $dep)
    {
    }
}

test('LK-D10: buses expose their registration map for build-time tooling', function () {
    $container = new Container();
    $bus = new CommandBus($container);
    $bus->register(R4_Command::class, R4_Handler::class);
    $queryBus = new QueryBus($container);
    $queryBus->register(R4_Query::class, R4_QueryHandler::class);

    assertSame([R4_Command::class => R4_Handler::class], $bus->handlers());
    assertSame([R4_Query::class => R4_QueryHandler::class], $queryBus->handlers());
});

test('LK-D10: bus handlers reachable from the dev container become compile roots automatically', function () {
    $container = new Container();
    $container->bind(CommandBus::class, [R4_Factories::class, 'commandBus']);
    $container->bind(QueryBus::class, [R4_Factories::class, 'queryBus']);

    $outPath = sys_get_temp_dir() . '/lk-r4-' . bin2hex(random_bytes(6)) . '.php';
    $command = new OptimizeCommand(devContainer: $container, servicesOutputPath: $outPath);

    ob_start();
    $exit = $command->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit, $output);
    // Both handlers were listed NOWHERE else — the bus path found them.
    assertStringContainsString('[root] ' . R4_Handler::class, $output);
    assertStringContainsString('[root] ' . R4_QueryHandler::class, $output);

    $compiled = CompiledContainer::fromFile($outPath);
    // The production-facing invariant: dev boot could autowire these; now
    // compiled boot resolves them too, by name, from the artifact.
    assertInstanceOf(R4_Handler::class, $compiled->get(R4_Handler::class));
    assertInstanceOf(R4_QueryHandler::class, $compiled->get(R4_QueryHandler::class));
    assertStringContainsString('Container parity probe:', $output);
    assertStringContainsString('0 mismatches', $output);
    unlink($outPath);
});

test('LK-D10: an explicit bus param works even when the bus is not in the dev container', function () {
    $container = new Container(); // no CommandBus binding at all
    $bus = new CommandBus($container);
    $bus->register(R4_Command::class, R4_Handler::class);

    $outPath = sys_get_temp_dir() . '/lk-r4-' . bin2hex(random_bytes(6)) . '.php';
    $command = new OptimizeCommand(devContainer: $container, servicesOutputPath: $outPath, commandBus: $bus);

    ob_start();
    $exit = $command->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit, $output);
    assertStringContainsString('[root] ' . R4_Handler::class, $output);
    assertInstanceOf(R4_Handler::class, CompiledContainer::fromFile($outPath)->get(R4_Handler::class));
    unlink($outPath);
});

test('LK-D10: unreachable bus does not break optimize — it says why it was skipped and how to fix parity by hand', function () {
    $container = new Container(); // no bus anywhere

    $outPath = sys_get_temp_dir() . '/lk-r4-' . bin2hex(random_bytes(6)) . '.php';
    $command = new OptimizeCommand(devContainer: $container, servicesOutputPath: $outPath);

    ob_start();
    $exit = $command->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit, $output);
    assertStringContainsString('[skip] CommandBus is not reachable', $output);
    assertStringContainsString('[skip] QueryBus is not reachable', $output);
    assertStringContainsString('extraRootIds', $output);
    unlink($outPath);
});

test('LK-D10: compiled-boot NotFoundException for a CONCRETE class names the real fixes (bus/extraRootIds/bind)', function () {
    $container = new Container(); // nothing compiled that knows R4_NeverCompiled
    $outPath = sys_get_temp_dir() . '/lk-r4-' . bin2hex(random_bytes(6)) . '.php';
    (new OptimizeCommand(devContainer: $container, servicesOutputPath: $outPath))->run(['--no-parity-probe']);

    try {
        CompiledContainer::fromFile($outPath)->get(R4_NeverCompiled::class);
        fail('expected NotFoundException');
    } catch (\LombokClarion\Container\Exceptions\NotFoundException $e) {
        assertStringContainsString('LK-D10', $e->getMessage());
        assertStringContainsString('CommandBus/QueryBus handler', $e->getMessage());
        assertStringContainsString('$extraRootIds', $e->getMessage());
        assertStringContainsString('bind(' . R4_NeverCompiled::class . '::class', $e->getMessage());
    }

    // The interface-shaped message is UNCHANGED (back-compat pinned):
    try {
        CompiledContainer::fromFile($outPath)->get(R4_UnboundInterface::class);
        fail('expected NotFoundException');
    } catch (\LombokClarion\Container\Exceptions\NotFoundException $e) {
        assertStringContainsString('never auto-wires interfaces', $e->getMessage());
        assertStringNotContainsString('LK-D10', $e->getMessage());
    }
    unlink($outPath);
});

test('LK-D10: the parity probe REPORTS a dev-only resolution instead of staying silent', function () {
    $container = new Container();
    $container->bind(R4_HiddenDepHolder::class, [R4_Factories::class, 'serviceWithHiddenDep']);

    $outPath = sys_get_temp_dir() . '/lk-r4-' . bin2hex(random_bytes(6)) . '.php';
    $command = new OptimizeCommand(devContainer: $container, servicesOutputPath: $outPath);

    ob_start();
    $exit = $command->run([]);
    $output = ob_get_clean();

    assertSame(0, $exit, 'report, not a fatal: ' . $output);
    assertStringContainsString('[parity]', $output);
    assertStringContainsString(R4_HiddenDepHolder::class, $output);
    assertStringContainsString('LK-D10 gap', $output);
    assertStringContainsString('MISMATCH(ES)', $output);
    unlink($outPath);
});

test('LK-D10: --no-parity-probe skips the probe entirely', function () {
    $container = new Container();
    $container->bind(R4_HiddenDepHolder::class, [R4_Factories::class, 'serviceWithHiddenDep']);

    $outPath = sys_get_temp_dir() . '/lk-r4-' . bin2hex(random_bytes(6)) . '.php';
    $command = new OptimizeCommand(devContainer: $container, servicesOutputPath: $outPath);

    ob_start();
    $exit = $command->run(['--no-parity-probe']);
    $output = ob_get_clean();

    assertSame(0, $exit, $output);
    assertStringContainsString('parity probe skipped', $output);
    assertStringNotContainsString('[parity]', $output);
    unlink($outPath);
});
