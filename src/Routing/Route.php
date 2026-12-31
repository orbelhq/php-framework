<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Clock\Duration;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Isolation;
use Orbel\Security\Limit;

final class Route
{
    private const int LARGEST_BODY = 50 << 20;

    private const int LONGEST_TIMEOUT = 300;

    /** @internal */
    public private(set) bool $isPublic = false;

    /** @internal */
    public private(set) bool $asksRecentLogin = false;

    /**
     * @internal
     * @var list<class-string>
     */
    public private(set) array $programs = [];

    /** @internal */
    public private(set) int $maxBytes = 1 << 20;

    /** @internal */
    public private(set) int $timeoutSeconds = 30;

    /** @internal the usual time of a call when there is none */
    public private(set) ?int $callSeconds = null;

    /** @internal */
    public private(set) int $statementSeconds = Engine::STATEMENT_SECONDS;

    /** @internal */
    public private(set) int $maxItems = PageRequest::MAX;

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
    public private(set) ?Feature $feature = null;

    /** @internal */
    public private(set) ?string $etag = null;

    /** @internal */
    public private(set) Isolation $isolation = Isolation::ReadCommitted;

    /** @internal */
    public private(set) bool $readsCopy = false;

    /** @internal */
    public private(set) bool $isInTransaction;

    /** @internal */
    public private(set) bool $checksIfMatch = true;

    /**
     * @internal
     * @var array<string, string> the names, by field
     */
    public private(set) array $headers = [];

    /** @internal */
    public private(set) ?WebhookService $webhook = null;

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
        RouteCollector::add($this);
    }

    /** @param class-string $action */
    public static function get(string $path, string $action, string $actionMethod = 'run'): self
    {
        return new self('GET', $path, $action, $actionMethod, 200, true);
    }

    /** @param class-string $action */
    public static function post(string $path, string $action, int $status = 200): self
    {
        if (!in_array($status, [200, 201, 204], true)) {
            throw new LogicException("{$path}: a POST succeeds with 200, 201 when it creates, or 204 (H13).");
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
     * Not only the signed in users, but also the programs that they let in: `->accepts(ApiKeys::class)`.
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

    /** Two of these writes never decide on what the other one is changing. */
    public function serializable(): self
    {
        $this->accept($this->isInTransaction, '->serializable() is for a write in a transaction (T14)');
        $this->isolation = Isolation::Serializable;

        return $this;
    }

    /** All that this read asks sees the same moment. */
    public function repeatableRead(): self
    {
        $this->accept($this->isRead, '->repeatableRead() is for a read (T14)');
        $this->isolation = Isolation::RepeatableRead;

        return $this;
    }

    /** The copy of the database is a little late: a thing that was just created can be missing. */
    public function fromReplica(): self
    {
        $this->accept($this->isRead, '->fromReplica() is for a read (D13)');
        $this->readsCopy = true;

        return $this;
    }

    /** For an action that calls a service. It stores with a `UnitOfWork`. */
    public function outsideTransaction(): self
    {
        $isUsualWrite = $this->isInTransaction && $this->isolation === Isolation::ReadCommitted;
        $this->accept(
            $this->method === 'POST' && $isUsualWrite,
            '->outsideTransaction() is for a POST that writes, without ->serializable() (T15)',
        );
        $this->isInTransaction = false;

        return $this;
    }

    /**
     * For the addresses of the core, where nothing is written over.
     *
     * @internal
     */
    public function withoutIfMatch(): self
    {
        $this->checksIfMatch = false;

        return $this;
    }

    public function maxPageSize(int $items): self
    {
        if ($items < 1 || $items > 1_000) {
            throw new LogicException("{$this->path}: maxPageSize() accepts 1 to 1000 items (P22).");
        }

        $this->maxItems = $items;

        return $this;
    }

    /** `->maxBody('5 MB')`: 50 MB at most. */
    public function maxBody(string $size): self
    {
        $bytes = ByteSize::inBytes($size);

        if ($bytes === null || $bytes > self::LARGEST_BODY) {
            throw new LogicException("{$this->path}: write maxBody() as '5 MB' or '500 KB', 50 MB at most (P22).");
        }

        $this->maxBytes = $bytes;

        return $this;
    }

    /** `->timeout('2 minutes')`: 5 minutes at most. */
    public function timeout(string $duration): self
    {
        $seconds = Duration::inSeconds($duration);

        if ($seconds === null || $seconds > self::LONGEST_TIMEOUT) {
            throw new LogicException(
                "{$this->path}: write timeout() as '40 seconds' or '2 minutes', 5 minutes at most (P22).",
            );
        }

        $this->timeoutSeconds = $seconds;
        $this->callSeconds = $seconds;
        $this->statementSeconds = max(Engine::STATEMENT_SECONDS, $seconds);

        return $this;
    }

    private function accept(bool $isRight, string $rule): void
    {
        if (!$isRight) {
            throw new LogicException("{$this->path}: {$rule}.");
        }
    }
}
