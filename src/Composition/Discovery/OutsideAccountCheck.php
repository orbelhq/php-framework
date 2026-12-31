<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeyRoutes;

/**
 * Refuses what needs a session, in a project whose users have their account in another service.
 *
 * @internal
 */
final class OutsideAccountCheck
{
    /** @param list<Route> $routes the ones of the project */
    public static function check(ProjectNeeds $project, array $routes): void
    {
        if ($project->usesSessions) {
            throw self::refusal(
                'this project cannot open or end sessions. '
                . 'Keep the line OutsideAccounts::from(…), or the actions that receive Sessions (J66)',
            );
        }

        if ($project->keepsDevices()) {
            throw self::refusal(
                'no session says when a phone stops receiving. Write a class that implements PushAddresses (B33)',
            );
        }

        foreach ($routes as $route) {
            self::checkRoute($route);
        }
    }

    private static function checkRoute(Route $route): void
    {
        $name = "{$route->method} {$route->path}";

        if ($route->asksRecentLogin) {
            throw self::refusal("nobody knows when they signed in. Take ->recentLogin() away from {$name} (J70)");
        }

        if (ApiKeyRoutes::areNeededBy([$route])) {
            throw self::refusal("a key would still work once they leave. Take ->accepts() away from {$name} (J70)");
        }
    }

    private static function refusal(string $reason): LogicException
    {
        return new LogicException("The users of this project have their account in another service: {$reason}.");
    }
}
