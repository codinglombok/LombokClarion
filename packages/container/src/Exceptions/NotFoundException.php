<?php

declare(strict_types=1);

namespace LombokClarion\Container\Exceptions;

/**
 * Thrown when an interface, abstract class, or unbound identifier is
 * requested. LombokClarion never auto-wires interfaces — every interface
 * must have an explicit binding registered in bootstrap/services.php.
 */
class NotFoundException extends ContainerException
{
    public static function forId(string $id): self
    {
        return new self(sprintf(
            'No binding registered for "%s". LombokClarion never auto-wires ' .
            'interfaces or abstract classes — add an explicit binding in ' .
            'bootstrap/services.php (e.g. $services->bind(%s::class, ...)).',
            $id,
            $id
        ));
    }

    /**
     * Finding LK-D10 — the compiled-container variant for an id that IS an
     * existing, concrete class. The generic message above points at
     * interfaces, but the case that actually bites applications is a
     * concrete class the dev boot autowires freely (CommandBus/QueryBus
     * handlers are the classic case): compiled boot only knows what
     * `optimize` compiled, so the message has to name the three real ways
     * out instead of the interface-shaped one.
     */
    public static function forConcreteClass(string $id): self
    {
        return new self(sprintf(
            'No binding registered for "%s" — and the compiled container only knows what ' .
            '`optimize` compiled, while dev boot autowires concrete classes. That mismatch ' .
            'is finding LK-D10; close it in ONE of these ways: (1) if this class is a ' .
            'CommandBus/QueryBus handler registered in bootstrap, make sure the bus resolves ' .
            'from the dev container — optimize picks its handler registrations up automatically; ' .
            '(2) add the class to OptimizeCommand\'s $extraRootIds; ' .
            '(3) bind it explicitly: $services->bind(%s::class, %s::class).',
            $id,
            $id,
            $id
        ));
    }
}
