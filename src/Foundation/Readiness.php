<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use LogicException;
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
    public function __construct(private DatabaseState $database, private ?Keys $keys, private array $checks) {}

    /**
     * The state of the database. One that only reads leaves the API ready: every instance shares it, and without them
     * nothing would answer the reads.
     *
     * PHP-FPM has no other start that would miss the table of the keys.
     *
     * @throws HttpException 503 when the API cannot answer
     * @throws LogicException when the table of the keys is not there
     */
    public function check(): string
    {
        try {
            $state = $this->database->now();
            $this->keys?->check();
        } catch (PDOException $error) {
            throw new HttpException(503, 'The database does not answer.', $error);
        }

        foreach ($this->checks as $check) {
            self::run($check);
        }

        return $state;
    }

    /**
     * @param Closure(): mixed $check
     */
    private static function run(Closure $check): void
    {
        try {
            $check();
        } catch (Throwable $error) {
            throw new HttpException(503, 'What the API needs does not answer.', $error);
        }
    }
}
