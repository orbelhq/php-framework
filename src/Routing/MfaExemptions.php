<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\SignIn\FinishSignIn;
use Orbel\Security\SignIn\Mfa;

/**
 * The actions whose session opens without a second proof, checked against the routes that name them (J31).
 *
 * @internal
 */
final class MfaExemptions
{
    /** @param list<Route> $routes */
    public static function addTo(Mfa $mfa, array $routes): Mfa
    {
        $signIns = array_filter($routes, self::isASignIn(...));
        $unused = array_diff($mfa->exempted, array_column($signIns, 'action'));

        if ($unused !== []) {
            throw new LogicException(
                implode(' and ', $unused) . ' is exempted from the second proof, and no route names it. '
                . 'Take this exemption away (J31).',
            );
        }

        $exempting = array_filter($signIns, static fn(Route $route): bool => $route->isWithoutMfa);
        $actions = array_map(static fn(Route $route): string => (string) $route->action, $exempting);
        $exempted = array_values(array_unique($actions));
        $all = $mfa->exempting($exempted);

        foreach (array_diff_key($signIns, $exempting) as $route) {
            self::refuseHalfExemption($route, $exempted);
            self::checkAnswer($route, $all);
        }

        return $all;
    }

    private static function isASignIn(Route $route): bool
    {
        return $route->action !== FinishSignIn::class
            && in_array(NewSession::class, $route->call()?->shown() ?? [], true);
    }

    /**
     * The exemption is the one of the action, so another address of it would open sessions in silence.
     *
     * @param list<string> $exempted
     */
    private static function refuseHalfExemption(Route $route, array $exempted): void
    {
        if (in_array($route->action, $exempted, true)) {
            throw new LogicException(
                "{$route->method} {$route->path}: another route of {$route->action} says ->withoutMfa(). "
                . 'Write it on both, or on none (J31).',
            );
        }
    }

    private static function checkAnswer(Route $route, Mfa $mfa): void
    {
        $waits = in_array(NextStep::class, $route->call()?->shown() ?? [], true);

        if (!$waits && $mfa->isAskedAfter((string) $route->action)) {
            throw new LogicException(
                "{$route->method} {$route->path}: this project asks a second proof, so {$route->action} returns "
                . 'NewSession|NextStep (J31).',
            );
        }
    }
}
