<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Orbel\Domain\Page;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * The `?page=` and `?per_page=` query parameters of an action that reads a `Page`, for the OpenAPI document and the
 * MCP tools: a client sees how to reach the next page.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Pagination
{
    private const array PARAMETERS = [
        'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
        'per_page' => [
            'type' => 'integer',
            'minimum' => 1,
            'maximum' => Page::MAX_SIZE,
            'default' => Page::DEFAULT_SIZE,
        ],
    ];

    /**
     * @param Closure|array{class-string, string} $handler
     *
     * @return array<string, array<string, int|string>> name => JSON schema, empty when the action is not paginated
     */
    public static function parameters(Closure|array $handler): array
    {
        return array_any(self::reflection($handler)->getParameters(), self::isPage(...)) ? self::PARAMETERS : [];
    }

    /**
     * @param Closure|array{class-string, string} $handler
     */
    private static function reflection(Closure|array $handler): ReflectionFunctionAbstract
    {
        return $handler instanceof Closure ? new ReflectionFunction($handler) : new ReflectionMethod(...$handler);
    }

    private static function isPage(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType && $type->getName() === Page::class;
    }
}
