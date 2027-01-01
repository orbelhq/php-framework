<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Tools;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\CallerRecognition;
use Orbel\Http\Server\ErrorAnswer;
use Orbel\Http\Server\Limits\ExceededQuota;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Http\Server\Limits\RateLimitHeaders;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Route;
use Orbel\Security\Authentication;
use Orbel\Security\Guard;
use Throwable;

/**
 * Finds the tools that a caller can use, without calling any of them.
 *
 * @internal
 */
final readonly class ToolAccess
{
    /** @var list<class-string> what one tool at least accepts */
    private array $programs;

    /**
     * @param array<class-string, Guard> $guards the ones of these routes
     * @param list<Route> $routes the ones that are tools
     */
    public function __construct(
        private CallerRecognition $callers,
        private RateLimiter $limits,
        private Features $features,
        private array $guards,
        public array $routes,
    ) {
        $this->programs = array_values(array_unique(array_merge(...array_column($routes, 'programs'))));
    }

    /**
     * Gives the ones that this caller can use. Counts for one request, as any other address.
     *
     * @param Closure(list<Route>): OutgoingResponse $answer
     */
    public function list(Request $request, Closure $answer): OutgoingResponse
    {
        return $this->counted($request, fn(Authentication $known): OutgoingResponse
            => $answer($this->usableBy($this->signedIn($known), $this->routes)));
    }

    /** As the route will see this caller. Counts nothing: the route does, or what refuses the call. */
    public function canUse(Request $request, Route $tool): bool
    {
        $known = $this->callers->withoutRoute($request, $tool->path, $tool->programs);

        return ($tool->isPublic || $known->caller->id !== '') && $this->usableBy($known, [$tool]) !== [];
    }

    /**
     * For a tool that this caller cannot use, or that does not exist: both have the same answer (U3).
     *
     * @param Closure(): OutgoingResponse $answer
     */
    public function refuseTool(Request $request, Closure $answer): OutgoingResponse
    {
        return $this->counted($request, function (Authentication $known) use ($answer): OutgoingResponse {
            $this->signedIn($known);

            return $answer();
        });
    }

    /**
     * For a call that stops before its route.
     *
     * @param Closure(): OutgoingResponse $answer
     */
    public function refuseCall(Request $request, Closure $answer): OutgoingResponse
    {
        return $this->counted($request, static fn(Authentication $known): OutgoingResponse => $answer());
    }

    /** @param Closure(Authentication): OutgoingResponse $answer */
    private function counted(Request $request, Closure $answer): OutgoingResponse
    {
        try {
            $known = $this->callers->withoutRoute($request, $request->path, $this->programs);
            $quota = $this->limits->count($known);
        } catch (Throwable $error) {
            return ErrorAnswer::to($error);
        }

        try {
            ExceededQuota::refuse($quota, $known->caller, $request->path);
            $response = $answer($known);
        } catch (Throwable $error) {
            $response = ErrorAnswer::to($error);
        }

        return $response->withHeadersOfTheCore(RateLimitHeaders::of($quota, [], []));
    }

    /** An application asks its user to sign in only when it is refused. */
    private function signedIn(Authentication $known): Authentication
    {
        $isForEverybody = array_all($this->routes, static fn(Route $route): bool => $route->isPublic);

        return $known->caller->id !== '' || $isForEverybody
            ? $known
            : throw Problem::notSignedIn($known->refusal);
    }

    /**
     * @param list<Route> $routes
     * @return list<Route>
     */
    private function usableBy(Authentication $known, array $routes): array
    {
        $guards = new GuardAnswers($this->guards);

        return array_values(array_filter($routes, function (Route $route) use ($known, $guards): bool {
            $seen = self::seenBy($route, $known);

            return ($route->isPublic || $known->isAccepted($route->programs))
                && $this->isOpenFor($route, $seen)
                && $guards->allow($route->guards, $seen);
        }));
    }

    /** Only a session is looked at on a public route (J11). */
    private static function seenBy(Route $route, Authentication $known): Caller
    {
        $caller = $known->caller;

        return $route->isPublic && $known->program !== null
            ? new Caller($caller->now, '', $caller->address)
            : $caller;
    }

    private function isOpenFor(Route $route, Caller $caller): bool
    {
        $feature = $route->feature;

        return $feature === null
            || $feature->isAnsweredWhenClosed()
            || $this->features->isOpenFor($feature->name, $caller);
    }
}
