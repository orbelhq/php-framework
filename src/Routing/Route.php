<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Routing\Features\Feature;
use Orbel\Security\Limits\Limit;
use Orbel\Security\SignIn\SignInMethod;

final class Route
{
    use RouteBounds;
    use RouteIsolation;

    /**
     * @internal
     * @var ?string null for a route of the core or of a package
     */
    public readonly ?string $domain;

    /** @internal */
    public private(set) bool $isPublic = false;

    /** @internal */
    public private(set) bool $asksRecentLogin = false;

    /**
     * @internal
     * @var list<class-string>
     */
    public private(set) array $programs = [];

    /**
     * @internal
     * @var list<class-string>
     */
    public private(set) array $guards = [];

    /**
     * @internal
     * @var list<class-string>
     */
    public private(set) array $middlewares = [];

    /**
     * @internal
     * @var list<Limit>
     */
    public private(set) array $limits = [];

    /**
     * @internal
     * @var ?string the field that names the user
     */
    public private(set) ?string $signInField = null;

    /** @internal */
    public private(set) bool $isWithoutMfa = false;

    /** @internal */
    public private(set) ?Feature $feature = null;

    /** @internal */
    public private(set) ?Deprecation $deprecation = null;

    /** @internal */
    public private(set) ?string $etag = null;

    /**
     * @internal
     * @var array<string, string> the names, by field
     */
    public private(set) array $headers = [];

    /** @internal */
    public private(set) ?WebhookService $webhook = null;

    /** @internal */
    public private(set) bool $sendsFile = false;

    /**
     * @internal
     * @var ?string what an AI reads to choose it, null for a route that no AI sees
     */
    public private(set) ?string $tool = null;

    /** @param ?class-string $action null when a webhook chooses it by its type */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly ?string $action,
        public readonly string $actionMethod,
        public readonly int $status,
        public readonly bool $isRead = false,
    ) {
        $this->isInTransaction = !$isRead;
        $file = RouteCollector::opened($path);
        $this->domain = $file->domain;
        $file->add($this);
    }

    /** @param class-string $action */
    public static function get(string $path, string $action, string $actionMethod = 'run'): self
    {
        return new self('GET', $path, $action, $actionMethod, 200, true);
    }

    /**
     * Sends the file whose `FileId` this method returns.
     *
     * @param class-string $action
     */
    public static function file(string $path, string $action, string $actionMethod): self
    {
        $route = self::get($path, $action, $actionMethod);
        $route->sendsFile = true;

        return $route;
    }

    /** @param class-string $action */
    public static function post(string $path, string $action, int $status = 200): self
    {
        if (!in_array($status, [200, 201, 202, 204], true)) {
            throw new LogicException(
                "{$path}: a POST succeeds with 200, 201 when it creates, 202 when the rest comes later, or 204 (H13).",
            );
        }

        return new self('POST', $path, $action, 'run', $status);
    }

    /** @param class-string $action */
    public static function patch(string $path, string $action): self
    {
        return new self('PATCH', $path, $action, 'run', 200);
    }

    /** @param class-string $action */
    public static function delete(string $path, string $action): self
    {
        return new self('DELETE', $path, $action, 'run', 200);
    }

    /**
     * A phone number or a name must not be written in an address, so this read is a POST on `/search`.
     *
     * @param class-string $action
     */
    public static function search(string $path, string $action, string $actionMethod): self
    {
        return new self('POST', "{$path}/search", $action, $actionMethod, 200, true);
    }

    /**
     * The signature of the service says who calls, so nobody signs in.
     *
     * @internal
     */
    public static function webhook(string $path, WebhookService $service): void
    {
        $route = new self('POST', $path, null, 'run', 204);
        $route->isPublic = true;
        $route->webhook = $service;
    }

    /** @internal the one that always answers, null for a webhook */
    public function call(): ?ActionMethod
    {
        return $this->action === null ? null : ActionMethod::of($this->action, $this->actionMethod);
    }

    /**
     * Puts a middleware around every route, before the ones of the route. Write them all in the same file.
     *
     * @param class-string $middleware
     */
    public static function globalMiddleware(string $middleware): void
    {
        RouteCollector::addGlobalMiddleware($middleware);
    }

    /** Anybody can call it, without signing in. */
    public function public(): self
    {
        $this->isPublic = true;

        return $this;
    }

    /** For what a stolen session must not do: the caller signed in less than 10 minutes ago. */
    public function recentLogin(): self
    {
        $this->asksRecentLogin = true;

        return $this;
    }

    /**
     * Not only the signed in users, but also these callers: `->accepts(ApiKeys::class)`, or a class that implements
     * `Callers`.
     *
     * @param class-string $program
     */
    public function accepts(string $program): self
    {
        $this->programs[] = $program;

        return $this;
    }

    /**
     * Only for the callers that this class allows. With several guards, all must say yes.
     *
     * @param class-string $guard
     */
    public function guard(string $guard): self
    {
        $this->guards[] = $guard;

        return $this;
    }

    /** @param class-string $middleware what measures, notes, or adds a header around this route */
    public function middleware(string $middleware): self
    {
        $this->middlewares[] = $middleware;

        return $this;
    }

    /**
     * `->limit('5 per 15 minutes', per: 'phone')`: how often one caller, one `ip` or one field can ask.
     *
     * @param list<string>|string $per with several names, their values are counted together
     */
    public function limit(string $limit, array|string $per = Limit::CALLER): self
    {
        $this->limits[] = Limit::read($limit, (array) $per);

        return $this;
    }

    /** `->limitSignInAttempts('email')`: a stranger cannot try many passwords on the user that this field names. */
    public function limitSignInAttempts(string $field): self
    {
        $this->signInField = $field;

        return $this;
    }

    /** For an action that opens a session: its proof is enough, even in a project that asks a second one. */
    public function withoutMfa(): self
    {
        $this->isWithoutMfa = true;

        return $this;
    }

    /**
     * Only for the callers for whom this feature is open. For the others, the route does not exist.
     *
     * @param ?class-string $otherwise the action that answers them instead
     */
    public function feature(string $name, ?string $otherwise = null): self
    {
        $this->feature = new Feature($name, $otherwise);

        return $this;
    }

    /**
     * `->deprecated(since: '2026-01-15', until: '2026-06-30', guide: 'https://example.com/v2')`: the answers say
     * that this address ends. It still answers after this day.
     */
    public function deprecated(string $since, string $until, string $guide): self
    {
        $this->deprecation = Deprecation::of($since, $until, $guide);

        return $this;
    }

    /** `->etag('version')`: the header `ETag` repeats this field of the view. */
    public function etag(string $field): self
    {
        $this->etag = $field;

        return $this;
    }

    /** `->header('X-Shop', 'shop')`: this field of the input comes from the header. */
    public function header(string $name, string $field): self
    {
        $this->headers[$field] = $name;

        return $this;
    }

    /** `->tool('Places an order.')`: an AI can use this route, and chooses it by this sentence. */
    public function tool(string $description): self
    {
        $this->tool = $description;

        return $this;
    }

    /**
     * Only an action with the name of a sign-in can open a session, and its answer holds the token.
     *
     * @internal
     */
    public function canRepeatItsAnswer(): bool
    {
        return $this->isInTransaction && SignInMethod::of((string) $this->action) === '';
    }

    /**
     * Two people never lose the change of the other one (H10).
     *
     * @internal
     */
    public function needsVersion(): bool
    {
        return in_array($this->method, ['PATCH', 'DELETE'], true) && $this->checksIfMatch && $this->isInTransaction;
    }
}
