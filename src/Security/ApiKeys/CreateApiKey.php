<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Observability\Log;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\CallerCheck;
use Orbel\Security\Crypt;
use Orbel\Validation\Fault;

/** @internal */
final readonly class CreateApiKey
{
    private const int KEYS_PER_USER = 50;

    private const string LONGEST_LIFE = '+1 year';

    private const string ADD = 'INSERT INTO api_keys '
        . '(key_hash, id, user_id, name, created_at, expires_at, signing_secret) VALUES (?, ?, ?, ?, ?, ?, ?)';

    public function __construct(
        private Transaction $transaction,
        private CallerCheck $sessions,
        private ApiKeyPrefix $prefix,
        private bool $areSignedRequestsAccepted,
    ) {}

    public function run(Caller $caller, CreateApiKeyInput $input): NewApiKey|NewSigningKey
    {
        $this->refuseUselessSecret($input);
        $end = self::end($caller->now, $input->expiresAt);
        ApiKeys::lock($this->transaction, $caller->id);
        $this->refuseEndedSession($input->authorization, $caller);
        $this->refuseTooMany($caller);

        $key = ApiKey::random($this->prefix);
        $id = ApiKeyId::new();
        $secret = $input->mustSign ? Crypt::encrypt($key->value) : null;
        $values = [$key->hash, $id, $caller->id, $input->name, $caller->now, $end, $secret];
        $this->transaction->execute(self::ADD, ...$values);
        $this->transaction->afterCommit(static fn() => Log::info('authn_token_created', 'An API key was created', [
            'user.id' => $caller->id,
            'client.address' => $caller->address,
        ]));

        return $input->mustSign
            ? new NewSigningKey($id, $key->value, $input->name, $end)
            : new NewApiKey($id, $key->value, $input->name, $end);
    }

    /** No route would accept its signatures. */
    private function refuseUselessSecret(CreateApiKeyInput $input): void
    {
        if ($input->mustSign && !$this->areSignedRequestsAccepted) {
            throw Problem::invalid([new Fault('mustSign', Fault::UNKNOWN_FIELD, 'is not known here')]);
        }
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
