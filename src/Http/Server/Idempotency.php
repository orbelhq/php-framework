<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use DateTimeImmutable;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Response;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction;
use Psr\Clock\ClockInterface;
use UnexpectedValueException;

/** @internal */
final readonly class Idempotency
{
    private const string LIFETIME = '24 hours';

    private const string KEEP = 'INSERT INTO idempotency_keys '
        . '(key_hash, request_hash, response, used_at) VALUES (?, ?, ?, ?)';

    private const string FILL = 'UPDATE idempotency_keys '
        . 'SET request_hash = ?, response = ?, used_at = ? WHERE key_hash = ?';

    private const string FIND = 'SELECT request_hash, response, used_at FROM idempotency_keys WHERE key_hash = ?';

    private const string OLD = 'SELECT key_hash FROM idempotency_keys WHERE used_at <= ? ORDER BY used_at LIMIT 10';

    public function __construct(private Transaction $transaction, private ClockInterface $clock) {}

    /** @param Closure(): Response $act */
    public function once(IdempotencyKey $key, string $requestHash, Closure $act): Response
    {
        $now = $this->clock->now();
        $isNew = $this->transaction->insertOrIgnore(self::KEEP, $key->hash, $requestHash, '', $now);
        $first = $isNew ? null : $this->first($key);

        if ($first === null) {
            $response = $act();
            $kept = $key->encrypter->encrypt(json_encode($response, JSON_THROW_ON_ERROR));

            // Another request can take away an old line of this key before this one holds it.
            if ($this->transaction->execute(self::FILL, $requestHash, $kept, $now, $key->hash) === 0) {
                $this->transaction->execute(self::KEEP, $key->hash, $requestHash, $kept, $now);
            }

            $this->forgetSomeOldKeys();

            return $response;
        }

        if ($first->text('request_hash') !== $requestHash) {
            throw new Problem(422, 'idempotency_key_reused', 'This key was used for another request.');
        }

        return self::read($key->encrypter->decrypt($first->text('response')));
    }

    /** Each new key takes several old ones away, so the table never grows for ever (P21). */
    private function forgetSomeOldKeys(): void
    {
        $rows = $this->transaction->rowsForUpdateSkipLocked(self::OLD, $this->oldest());

        if ($rows === []) {
            return;
        }

        $hashes = array_map(static fn(Row $row): string => $row->text('key_hash'), $rows);
        $this->transaction->execute('DELETE FROM idempotency_keys WHERE key_hash IN (?)', $hashes);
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

    private static function read(string $kept): Response
    {
        $parts = (array) json_decode($kept, true, flags: JSON_THROW_ON_ERROR);
        $status = $parts['status'] ?? null;
        $content = $parts['content'] ?? null;
        $headers = $parts['headers'] ?? null;

        if (!is_int($status) || !is_string($content) || !is_array($headers)) {
            throw new UnexpectedValueException('The stored response is not readable.');
        }

        $texts = [];

        foreach (array_filter($headers, is_string(...)) as $name => $value) {
            $texts[(string) $name] = $value;
        }

        return new Response($status, $content, $texts);
    }
}
