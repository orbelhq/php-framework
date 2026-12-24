<?php

declare(strict_types=1);

namespace Orbel\Idempotency;

use Closure;
use LogicException;
use Orbel\Database\Database;
use Orbel\Database\Prunable;
use Orbel\Http\HttpException;
use Override;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * The keys that the clients sent, in the database of the API, each with the answer that it got. Their table is one of
 * your migrations, which `orbel make migration idempotency` writes.
 *
 * A request first claims its key, for `LEASE` seconds: others then see that it runs. Its transaction holds the row to
 * its end, so a request that lasts longer keeps its key, and one that a crash cut short gives it back.
 *
 * @phpstan-type Row array{fingerprint: string, response: string, expires_at: int|numeric-string}
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Keys implements Prunable
{
    /** How long the key of a request that a crash cut short stays taken, in seconds. */
    private const int LEASE = 60;

    /** The states of a missing table: PostgreSQL, then MySQL. SQLite has a message alone. */
    private const array NO_TABLE = ['42P01', '42S02'];

    private const string MISSING = 'An idempotent() route needs the table idempotency_keys: run orbel make migration '
        . 'idempotency, then orbel migrate.';

    /**
     * @param int $lifetime how long an answer is kept, in seconds
     */
    public function __construct(private Database $database, private int $lifetime) {}

    /**
     * Takes the key for the attempt, or gives the answer that it already got.
     *
     * @return KeptResponse|null null when the attempt has the key: it runs, in {@see keep()}
     *
     * @throws HttpException 409 while another attempt has the key, 422 when the key had another request
     */
    public function claim(Attempt $attempt): ?KeptResponse
    {
        $row = $this->row($attempt);

        if ($row === null && $this->take($attempt)) {
            return null;
        }

        return self::answered($row ?? $this->row($attempt) ?? throw self::running(null), $attempt);
    }

    /**
     * @param Row $row
     *
     * @throws HttpException 409 while another attempt has the key, 422 when the key had another request
     */
    private static function answered(array $row, Attempt $attempt): KeptResponse
    {
        return match (true) {
            $row['fingerprint'] !== $attempt->fingerprint
                => throw new HttpException(422, 'This Idempotency-Key came with another request: send a new one.'),
            $row['response'] === '' => throw self::running($row),
            default => KeptResponse::stored($row['response']),
        };
    }

    /**
     * Runs the work of an attempt that has its key, and keeps its answer in the same transaction: both are stored, or
     * none is.
     *
     * @param Closure(): ResponseInterface $work
     *
     * @throws Throwable that of the work, once its writes are rolled back and its key given back
     */
    public function keep(Attempt $attempt, Closure $work): ResponseInterface
    {
        try {
            return $this->database->transaction(function () use ($attempt, $work): ResponseInterface {
                $this->hold($attempt);

                return $this->store($attempt, $work())->response();
            });
        } catch (FailedAnswerException $failure) {
            $this->release($attempt);

            return $failure->response;
        } catch (Throwable $error) {
            $this->release($attempt);

            throw $error;
        }
    }

    /**
     * @throws LogicException when the migration of the table is not there: each request would answer `500`
     * @throws PDOException when the database does not answer
     */
    public function check(): void
    {
        try {
            $this->database->select('SELECT expires_at FROM idempotency_keys WHERE id = ?', ['']);
        } catch (PDOException $error) {
            $isMissing = in_array($error->getCode(), self::NO_TABLE, true)
                || str_contains($error->getMessage(), 'no such table');

            throw $isMissing ? new LogicException(self::MISSING, 0, $error) : $error;
        }
    }

    /**
     * Deletes the keys whose answer is no longer kept.
     */
    #[Override]
    public function deleteExpired(): void
    {
        $this->database->run('DELETE FROM idempotency_keys WHERE expires_at <= ?', [time()]);
    }

    /**
     * @return Row|null
     */
    private function row(Attempt $attempt): ?array
    {
        /** @var list<Row> $rows */
        $rows = $this->database->select(
            'SELECT fingerprint, response, expires_at FROM idempotency_keys WHERE id = ? AND expires_at > ?',
            [$attempt->id, time()],
        );

        return $rows[0] ?? null;
    }

    /**
     * @return bool false when another attempt took the key in the meantime
     */
    private function take(Attempt $attempt): bool
    {
        $this->database->run(
            'DELETE FROM idempotency_keys WHERE id = ? AND expires_at <= ?',
            [$attempt->id, time()],
        );
        $unlessTaken = $this->database->dialect()->upsert();

        return $this->database->run(
            "INSERT INTO idempotency_keys (id, fingerprint, owner, response, expires_at)
                VALUES (?, ?, ?, '', ?) {$unlessTaken}",
            [$attempt->id, $attempt->fingerprint, $attempt->owner, time() + self::LEASE],
        ) === 1;
    }

    /**
     * Locks the row until the end of the transaction. The time changes, as MySQL counts only the rows that do.
     *
     * @throws HttpException 409 when the lease ended before the transaction began, and another attempt has the key
     */
    private function hold(Attempt $attempt): void
    {
        $held = $this->database->run(
            'UPDATE idempotency_keys SET expires_at = expires_at + 1 WHERE id = ? AND owner = ?',
            [$attempt->id, $attempt->owner],
        );

        if ($held !== 1) {
            throw self::running($this->row($attempt));
        }
    }

    /**
     * Without its owner, the row is no longer that of a request that runs: {@see release()} leaves it.
     *
     * @throws FailedAnswerException when the answer is an error of the server
     */
    private function store(Attempt $attempt, ResponseInterface $response): KeptResponse
    {
        if ($response->getStatusCode() >= 500) {
            throw new FailedAnswerException($response);
        }

        $kept = KeptResponse::of($response);
        $this->database->run(
            "UPDATE idempotency_keys SET owner = '', response = ?, expires_at = ? WHERE id = ?",
            [$kept->text, time() + $this->lifetime, $attempt->id],
        );

        return $kept;
    }

    /**
     * Gives the key back at once. Without its database, the end of the lease does.
     */
    private function release(Attempt $attempt): void
    {
        try {
            $this->database->run(
                'DELETE FROM idempotency_keys WHERE id = ? AND owner = ?',
                [$attempt->id, $attempt->owner],
            );
        } catch (PDOException) {
            return;
        }
    }

    /**
     * @param Row|null $row that of the request that runs, whose lease tells when to try again
     */
    private static function running(?array $row): HttpException
    {
        $left = (int) ($row['expires_at'] ?? 0) - time();

        return new HttpException(409, 'The first request with this Idempotency-Key still runs. Try again in a moment.')
            ->withHeaders(['Retry-After' => (string) max(1, $left)]);
    }
}
