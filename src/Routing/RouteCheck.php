<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Domain\Identifier;
use Orbel\Security\Limit;
use Orbel\Security\NewSession;
use Orbel\Security\SignInMethod;
use ReflectionNamedType;
use ReflectionProperty;

/** @internal */
final class RouteCheck
{
    private const string FORM = '#\A/v[1-9]\d*(?:/[a-z0-9]+(?:-[a-z0-9]+)*|/\{[a-z][A-Za-z0-9]*\})+\z#';

    public static function check(Route $route): void
    {
        preg_match_all('/\{\w+\}/', $route->path, $values);

        if (preg_match(self::FORM, $route->path) !== 1 || $values[0] !== array_unique($values[0])) {
            throw self::refusal(
                $route,
                'write the version, then plural names in small letters, such as /v1/order-items/{itemId} (H1).',
            );
        }

        self::checkCallers($route);

        $call = $route->call();

        if ($call !== null) {
            self::checkAction($route, $call);
        } elseif ($values[0] !== [] || ($route->webhook->actions ?? []) === []) {
            throw self::refusal(
                $route,
                'a webhook has an address without a value, and one type at least. '
                . "Write ->on('payment.succeeded', MarkOrderPaid::class) (B14).",
            );
        }
    }

    private static function checkCallers(Route $route): void
    {
        if ($route->isPublic && $route->asksRecentLogin) {
            throw self::refusal($route, 'nobody has to sign in there. Take ->public() or ->recentLogin() away (J30).');
        }

        if ($route->programs === []) {
            return;
        }

        if ($route->isPublic) {
            throw self::refusal($route, 'anybody can call it. Take ->public() or ->accepts() away (J11).');
        }

        if ($route->asksRecentLogin) {
            throw self::refusal($route, 'a program does not sign in. Take ->recentLogin() or ->accepts() away (J11).');
        }
    }

    private static function checkAction(Route $route, ActionMethod $call): void
    {
        if ($route->maxItems !== PageRequest::MAX && !$call->givesAPage()) {
            throw self::refusal($route, '->maxPageSize() is for a list, that returns a Page (P22).');
        }

        if ($route->status === 204 && !$call->givesNothing()) {
            throw self::refusal($route, "204 has no content, so {$call->name()} returns void (H13).");
        }

        self::checkLimits($route, $call);
        self::checkSignIn($route, $call);
        self::checkVersion($route, $call);
        self::checkIdentifier($route, $call);
        self::checkOtherwise($route, $call);
    }

    private static function checkOtherwise(Route $route, ActionMethod $call): void
    {
        $otherwise = $route->feature?->otherwise();

        if ($otherwise === null) {
            return;
        }

        if ([$otherwise->shape(), $otherwise->view()] !== [$call->shape(), $call->view()]) {
            throw self::refusal($route, "{$otherwise->name()} receives and returns the same as {$call->name()} (E13).");
        }

        self::checkSignIn($route, $otherwise);
    }

    private static function checkLimits(Route $route, ActionMethod $call): void
    {
        $counted = array_merge(
            $route->signInField === null ? [] : [$route->signInField],
            ...array_map(static fn(Limit $limit): array => $limit->fieldNames(), $route->limits),
        );
        $known = $counted === [] ? [] : ActionSignature::of($call, $route->path)->namesOfOneValue();
        $unknown = array_diff($counted, $known);

        if ($unknown !== []) {
            $names = implode(', ', [Limit::IP, Limit::CALLER, ...$known]);
            $refused = implode(', ', $unknown);

            throw self::refusal(
                $route,
                "no value is sent as {$refused}, so the core cannot count it. Use {$names} (H20).",
            );
        }
    }

    private static function checkSignIn(Route $route, ActionMethod $call): void
    {
        if ($call->view() !== NewSession::class) {
            self::refuseLimitWithoutSignIn($route, $call);

            return;
        }

        if (SignInMethod::of($call->action) === '') {
            throw self::refusal($route, "{$call->action} opens a session. Name it " . SignInMethod::NAMES . ' (J15).');
        }

        if ($route->isPublic && $route->signInField === null) {
            throw self::refusal(
                $route,
                "anybody can try many passwords. Add ->limitSignInAttempts('email'), "
                . 'with the field that names the user (J5).',
            );
        }
    }

    /** The core remembers where a user signed in: an action that checks no password would tell it something false. */
    private static function refuseLimitWithoutSignIn(Route $route, ActionMethod $call): void
    {
        if ($route->signInField !== null) {
            throw self::refusal(
                $route,
                "->limitSignInAttempts() is for an action that returns NewSession, and {$call->action} does not. "
                . 'Use ->limit() (J5).',
            );
        }
    }

    private static function checkVersion(Route $route, ActionMethod $call): void
    {
        $view = $call->view();

        if ($route->etag !== null && ($call->givesAPage() || self::requiredType($view, $route->etag) !== 'int')) {
            throw self::refusal(
                $route,
                "->etag('{$route->etag}') names a field of the view that is an int, such as 'version' (E11).",
            );
        }
    }

    private static function checkIdentifier(Route $route, ActionMethod $call): void
    {
        if (($route->status !== 201 && !$call->givesAPage()) || $call->view() === NewSession::class) {
            return;
        }

        $view = $call->view();

        if (!is_subclass_of(self::requiredType($view, 'id'), Identifier::class)) {
            $rule = $call->givesAPage() ? 'the next page starts after it (E9)' : 'Location ends with it (E11)';

            throw self::refusal($route, "{$view} shows its id, an identifier: {$rule}.");
        }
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
