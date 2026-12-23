<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use LogicException;
use Orbel\Database\Database;
use Orbel\Http\HttpException;
use Orbel\Idempotency\Keys;
use PDOException;
use Throwable;

/**
 * Whether the API can answer: its database does, with the table of the idempotency keys when a route needs it, and so
 * does what the project adds with {@see Application::checks()}.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Readiness
{
    /**
     * @param Keys|null $keys null when no route is `idempotent()`
     * @param list<Closure(): mixed> $checks those of the project, each of which throws while it fails
     */
    public function __construct(private Database $database, private ?Keys $keys, private array $checks) {}

    /**
     * PHP-FPM has no other start that would miss the table of the keys.
     *
     * @throws HttpException 503 when the API cannot answer
     * @throws LogicException when the table of the keys is not there
     */
    public function check(): void
    {
        try {
            $this->database->select('SELECT 1');
            $this->keys?->check();
        } catch (PDOException $error) {
            throw new HttpException(503, 'The database does not answer.')->causedBy($error);
        }

        foreach ($this->checks as $check) {
            self::run($check);
        }
    }

    /**
     * @param Closure(): mixed $check
     */
    private static function run(Closure $check): void
    {
        try {
            $check();
        } catch (Throwable $error) {
            throw new HttpException(503, 'What the API needs does not answer.')->causedBy($error);
        }
    }
}
