<?php

declare(strict_types=1);

namespace Orbel\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Observability\Log;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;
use Orbel\Security\CallerCheck;
use Orbel\Validation\Fault;

/** @internal */
final readonly class CreateApiKey
{
    private const int KEYS_PER_USER = 50;

    private const string LONGEST_LIFE = '+1 year';

    public function __construct(
        private Transaction $transaction,
        private CallerCheck $sessions,
        private ApiKeyPrefix $prefix,
    ) {}

    public function run(Caller $caller, CreateApiKeyInput $input): NewApiKey
    {
        $end = self::end($caller->now, $input->expiresAt);
        ApiKeys::lock($this->transaction, $caller->id);
        $this->refuseEndedSession($input->authorization, $caller);
        $this->refuseTooMany($caller);

        $key = ApiKey::random($this->prefix);
        $id = ApiKeyId::new();
        $this->transaction->execute(
            'INSERT INTO api_keys (key_hash, id, user_id, name, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)',
            $key->hash,
            $id,
            $caller->id,
            $input->name,
            $caller->now,
            $end,
        );
        $this->transaction->afterCommit(static fn() => Log::info('authn_token_created', 'An API key was created', [
            'user.id' => $caller->id,
            'client.address' => $caller->address,
        ]));

        return new NewApiKey($id, $key->value, $input->name, $end);
    }

    private static function end(DateTimeImmutable $now, ?DateTimeImmutable $asked): DateTimeImmutable
    {
        $latest = $now->modify(self::LONGEST_LIFE);

        if ($asked !== null && ($asked <= $now || $asked > $latest)) {
            throw Problem::invalid([
                new Fault('expiresAt', 'out_of_range', 'must be in the future, and in one year at most'),
            ]);
        }

        return $asked ?? $latest;
    }

    /** Another action can suspend this user while this one waits for the lock. */
    private function refuseEndedSession(string $authorization, Caller $caller): void
    {
        if ($this->sessions->authenticate($authorization, $caller->address)->caller->id !== $caller->id) {
            throw Problem::unauthenticated('This session is over. Sign in again.');
        }
    }

    private function refuseTooMany(Caller $caller): void
    {
        $active = 'SELECT id FROM api_keys WHERE user_id = ? AND expires_at > ? LIMIT ' . self::KEYS_PER_USER;

        $keys = $this->transaction->rows(Statement::of($active, [$caller->id, $caller->now]));

        if (count($keys) === self::KEYS_PER_USER) {
            throw new TooManyApiKeys('You have ' . self::KEYS_PER_USER . ' API keys. End one, then create this one.');
        }
    }
}
