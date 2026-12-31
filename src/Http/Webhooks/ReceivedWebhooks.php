<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use DateTimeImmutable;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Transaction\Transaction;

/**
 * The numbers of the messages that an action did (B15).
 *
 * @internal
 */
final readonly class ReceivedWebhooks
{
    private const string LIFETIME = '30 days';
    private const string ADD = 'INSERT INTO received_webhooks (webhook_hash, received_at) VALUES (?, ?)';

    public function __construct(private Transaction $transaction) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('received_webhooks', 'webhook_hash', 'received_at', self::LIFETIME);
    }

    /**
     * In the transaction of the action: when it is refused, the service can send the message again.
     *
     * @param string $path where it arrived: two services can give the same number
     * @return bool false when the message came before
     */
    public function add(string $path, string $id, DateTimeImmutable $now): bool
    {
        // A database can take two numbers for the same one, when only their capital letters change.
        return $this->transaction->insertOrIgnore(self::ADD, hash('sha256', "{$path}\n{$id}"), $now);
    }
}
