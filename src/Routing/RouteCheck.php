<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\ActionSignature;
use Orbel\Application\PageRequest;
use Orbel\Security\Limits\Limit;
use Orbel\Security\NewSession;
use Orbel\Security\SignIn\FinishSignIn;
use Orbel\Security\SignIn\SignInMethod;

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

        if ($route->isPublic && $route->sendsFile && $route->guards !== []) {
            throw self::refusal(
                $route,
                'a cache gives a public file again without its guard. Take ->public() or ->guard() away (B9).',
            );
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

        self::checkLimits($route, $call);
        self::checkSignIn($route, $call);
        ViewCheck::check($route, $call);
        self::checkOtherwise($route, $call);
    }

    private static function checkOtherwise(Route $route, ActionMethod $call): void
    {
        $otherwise = $route->feature?->otherwise();

        if ($otherwise === null) {
            return;
        }

        if ([$otherwise->shape(), $otherwise->shown()] !== [$call->shape(), $call->shown()]) {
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
        if (!in_array(NewSession::class, $call->shown(), true)) {
            self::refuseWordsOfASignIn($route, $call);

            return;
        }

        if ($route->programs !== []) {
            throw self::refusal($route, 'only a user opens a session. Take ->accepts() away (J11).');
        }

        // It counts its own tries, and no field names the user.
        if ($call->action === FinishSignIn::class) {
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
    private static function refuseWordsOfASignIn(Route $route, ActionMethod $call): void
    {
        if ($route->isWithoutMfa) {
            throw self::refusal($route, '->withoutMfa() is for an action that returns NewSession (J31).');
        }

        if ($route->signInField !== null) {
            throw self::refusal(
                $route,
                "->limitSignInAttempts() is for an action that returns NewSession, and {$call->action} does not. "
                . 'Use ->limit() (J5).',
            );
        }
    }

    private static function refusal(Route $route, string $correction): LogicException
    {
        return new LogicException("{$route->method} {$route->path}: {$correction}");
    }
}
