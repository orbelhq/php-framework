<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Orbel\Http\Page;
use ReflectionFunction;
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
        $function = $handler instanceof Closure ? new ReflectionFunction($handler) : new ReflectionMethod(...$handler);
        $paginated = array_any(
            $function->getParameters(),
            static fn(ReflectionParameter $parameter): bool => $parameter->getType() instanceof ReflectionNamedType
                && $parameter->getType()->getName() === Page::class,
        );

        return $paginated ? self::PARAMETERS : [];
    }
}
