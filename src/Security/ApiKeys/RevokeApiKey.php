<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Transaction\Transaction;

/** @internal */
final readonly class RevokeApiKey
{
    public function __construct(private Transaction $transaction) {}

    public function run(Caller $caller, ApiKeyId $apiKeyId): void
    {
        $delete = 'DELETE FROM api_keys WHERE id = ? AND user_id = ?';

        if ($this->transaction->execute($delete, $apiKeyId, $caller->id) === 0) {
            throw NotFound::of(ApiKeyView::class);
        }

        $this->transaction->afterCommit(static fn() => Log::info('authn_token_revoked', 'An API key was ended', [
            'user.id' => $caller->id,
            'client.address' => $caller->address,
        ]));
    }
}
