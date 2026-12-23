<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use LogicException;
use Orbel\Database\Database;
use Orbel\Http\HttpException;
use Orbel\Idempotency\Keys;
use Orbel\Routing\Endpoint;
use PDOException;
use Throwable;

/**
 * Whether the API can answer: its database does, with the table of the idempotency keys when a route needs it, and so
 * does what the project adds with {@see Application::checks()}.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Readiness
{
    /** @var list<Closure> */
    private array $checks = [];

    public function __construct(private readonly Application $app) {}

    public function add(Closure ...$checks): void
    {
        $this->checks = [...$this->checks, ...array_values($checks)];
    }

    /**
     * Stops the start of an API that cannot keep the answers of its `idempotent()` routes.
     *
     * @throws LogicException when their table is not there
     */
    public function checkKeys(): void
    {
        if (array_any($this->app->router->endpoints, static fn(Endpoint $one): bool => $one->route->isIdempotent)) {
            $this->app->container->make(Keys::class)->check();
        }
    }

    /**
     * PHP-FPM has no other start that would miss the table of the keys.
     *
     * @throws HttpException 503 when the API cannot answer
     */
    public function check(): void
    {
        try {
            $this->app->container->make(Database::class)->select('SELECT 1');
            $this->checkKeys();
        } catch (PDOException $error) {
            throw new HttpException(503, 'The database does not answer.')->causedBy($error);
        }

        array_walk($this->checks, $this->run(...));
    }

    private function run(Closure $check): void
    {
        try {
            $this->app->container->call($check);
        } catch (Throwable $error) {
            throw new HttpException(503, 'What the API needs does not answer.')->causedBy($error);
        }
    }
}
