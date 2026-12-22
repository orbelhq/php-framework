<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Reads the signature of the handler of a route, a closure or the method of a controller.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class HandlerReflection
{
    /**
     * @param Closure|array{class-string, string} $handler
     */
    public static function of(Closure|array $handler): ReflectionFunctionAbstract
    {
        return $handler instanceof Closure ? new ReflectionFunction($handler) : new ReflectionMethod(...$handler);
    }

    /**
     * Whether the handler declares that it returns nothing (`void` or `null`), which the client reads as a `204`.
     *
     * @param Closure|array{class-string, string} $handler
     */
    public static function returnsNothing(Closure|array $handler): bool
    {
        $type = self::of($handler)->getReturnType();

        return $type instanceof ReflectionNamedType && in_array($type->getName(), ['void', 'null'], true);
    }
}
