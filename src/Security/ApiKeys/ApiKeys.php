<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use Orbel\Observability\Log;
use Orbel\Persistence\Transaction\Transaction;

/** `->accepts(ApiKeys::class)`: a program calls this route in the name of the user who gave it a key. */
final readonly class ApiKeys
{
    /** @internal */
    public function __construct(private Transaction $transaction) {}

    /** With `endAll()` when a user is suspended: a key does not end with a session. */
    public function revokeAll(string $userId): void
    {
        self::lock($this->transaction, $userId);
        $this->transaction->execute('DELETE FROM api_keys WHERE user_id = ?', $userId);
        $this->transaction->afterCommit(static function () use ($userId): void {
            Log::info('authn_token_revoked', 'The API keys of a user were ended', ['user.id' => $userId]);
        });
    }

    /**
     * No key of this user is created or ended until the transaction ends.
     *
     * @internal
     */
    public static function lock(Transaction $transaction, string $userId): void
    {
        $transaction->lock("api-keys {$userId}");
    }
}
