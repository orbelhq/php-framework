<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Idempotency;

use Closure;
use DateTimeImmutable;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction\Transaction;
use Override;
use Psr\Clock\ClockInterface;

/**
 * Keeps the responses in the transaction of the action: both exist, or none.
 *
 * @internal
 */
final readonly class SqlIdempotency implements Idempotency
{
    private const string LIFETIME = '24 hours';

    private const string KEEP = 'INSERT INTO idempotency_keys '
        . '(key_hash, request_hash, response, used_at) VALUES (?, ?, ?, ?)';

    private const string FILL = 'UPDATE idempotency_keys '
        . 'SET request_hash = ?, response = ?, used_at = ? WHERE key_hash = ?';

    private const string FIND = 'SELECT request_hash, response, used_at FROM idempotency_keys WHERE key_hash = ?';

    public function __construct(private Transaction $transaction, private ClockInterface $clock) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('idempotency_keys', 'key_hash', 'used_at', self::LIFETIME);
    }

    #[Override]
    public function once(IdempotencyKey $key, Closure $transaction, Closure $action): OutgoingResponse
    {
        return $transaction(fn(): OutgoingResponse => $this->onceHere($key, $action));
    }

    /** @param Closure(): OutgoingResponse $action */
    private function onceHere(IdempotencyKey $key, Closure $action): OutgoingResponse
    {
        $now = $this->clock->now();
        $isNew = $this->transaction->insertOrIgnore(self::KEEP, $key->hash, $key->requestHash, '', $now);
        $first = $isNew ? null : $this->first($key);

        if ($first !== null) {
            return new StoredResponse($first->text('request_hash'), $first->text('response'))->read($key);
        }

        $response = $action();
        $kept = StoredResponse::of($key, $response);

        // The cleaning can take away an old line of this key before this request holds it.
        if ($this->transaction->execute(self::FILL, $kept->requestHash, $kept->encrypted, $now, $key->hash) === 0) {
            $this->transaction->execute(self::KEEP, $key->hash, $kept->requestHash, $kept->encrypted, $now);
        }

        return $response;
    }

    private function oldest(): DateTimeImmutable
    {
        return $this->clock->now()->modify('-' . self::LIFETIME);
    }

    private function first(IdempotencyKey $key): ?Row
    {
        $row = $this->transaction->rowsForUpdate(self::FIND, $key->hash)[0] ?? null;

        return $row !== null && $row->time('used_at') > $this->oldest() ? $row : null;
    }
}
