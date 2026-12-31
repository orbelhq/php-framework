<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Authentication;
use Orbel\Security\Program;

/**
 * Knows who gave a key to the program that calls.
 *
 * @internal
 */
final readonly class ApiKeyCallers
{
    private const string HOLDER = 'SELECT id, user_id, last_used_at FROM api_keys '
        . 'WHERE key_hash = ? AND expires_at > ? AND signing_secret IS NULL';

    /** Writing each use would make a write of each read (J10). */
    private const string BETWEEN_TWO_USES = '-1 hour';

    /** @param Source $reads for a request that is not in a transaction yet */
    public function __construct(private Source $reads, private Transaction $transaction) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('api_keys', 'key_hash', 'expires_at');
    }

    /** @return ?Authentication null when this header holds no key that is still good */
    public function authenticate(string $authorization, Caller $visitor): ?Authentication
    {
        $key = ApiKey::in($authorization);
        $rows = $key === null ? [] : $this->reads->rows(Statement::of(self::HOLDER, [$key->hash, $visitor->now]));

        if ($rows === []) {
            return null;
        }

        return new Authentication(
            new Caller($visitor->now, $rows[0]->text('user_id'), $visitor->address),
            program: self::program(ApiKeys::class, $rows[0]),
        );
    }

    /** @param class-string $kind */
    public static function program(string $kind, Row $key): Program
    {
        $lastUse = $key->isEmpty('last_used_at') ? null : $key->time('last_used_at');

        return new Program($kind, $key->text('id'), $lastUse);
    }

    /** The answer does not depend on it, so a failure is only logged. */
    public function noteUse(Program $key, DateTimeImmutable $now): void
    {
        $hourAgo = $now->modify(self::BETWEEN_TWO_USES);

        if ($key->lastUsedAt > $hourAgo) {
            return;
        }

        // Two requests can find the same old use.
        $note = 'UPDATE api_keys SET last_used_at = ? WHERE id = ? AND (last_used_at IS NULL OR last_used_at <= ?)';

        try {
            $this->transaction->run(fn(): int => $this->transaction->execute($note, $now, $key->id, $hourAgo));
        } catch (DatabaseError $error) {
            Log::exception($error);
        }
    }
}
