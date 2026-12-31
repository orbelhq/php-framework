<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\View;
use Orbel\Domain\Identifier;
use Orbel\Security\NewSession;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Checks that an action shows what its route promises.
 *
 * @internal
 */
final class ViewCheck
{
    public static function check(Route $route, ActionMethod $call): void
    {
        if ($route->status === 204 && !$call->givesNothing()) {
            throw self::refusal($route, "204 has no content, so {$call->name()} returns void (H13).");
        }

        if ($route->sendsFile !== $call->givesAFile()) {
            throw self::refusal($route, "Route::file(), and no other one, is for a method that returns a FileId (B9).");
        }

        if ($route->etag !== null && ($call->givesAPage() || !self::isShown($call, $route->etag, 'int'))) {
            throw self::refusal(
                $route,
                "->etag('{$route->etag}') names a field of the view that is an int, such as 'version' (E11).",
            );
        }

        self::checkIdentifier($route, $call);
    }

    private static function checkIdentifier(Route $route, ActionMethod $call): void
    {
        $isASignIn = in_array(NewSession::class, $call->shown(), true);

        if (($route->status !== 201 && !$call->givesAPage()) || $isASignIn) {
            return;
        }

        if (!self::isShown($call, 'id', Identifier::class)) {
            $rule = $call->givesAPage() ? 'the next page starts after it (E9)' : 'Location ends with it (E11)';

            throw self::refusal($route, "{$call->name()} shows its id, an identifier: {$rule}.");
        }
    }

    /** @return bool whether each view always has this field, of this type */
    private static function isShown(ActionMethod $call, string $field, string $type): bool
    {
        $views = $call->shown();

        return $views !== [] && array_all($views, static function (string $view) use ($field, $type): bool {
            $shown = self::requiredType($view, $field);

            return $shown === $type || is_subclass_of($shown, $type);
        });
    }

    /** @param class-string $view */
    private static function requiredType(string $view, string $field): string
    {
        $type = property_exists($view, $field) ? new ReflectionProperty($view, $field)->getType() : null;

        return $type instanceof ReflectionNamedType && !$type->allowsNull() ? $type->getName() : '';
    }

    private static function refusal(Route $route, string $correction): LogicException
    {
        return new LogicException("{$route->method} {$route->path}: {$correction}");
    }
}
