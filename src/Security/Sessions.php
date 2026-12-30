<?php

declare(strict_types=1);

namespace Orbel\Security;

use InvalidArgumentException;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Orbel\Persistence\Transaction;

final readonly class Sessions
{
    private const int LONGEST_DEVICE_NAME = 100;

    /** @internal */
    public function __construct(
        private Transaction $transaction,
        private SessionStore $stored,
        private SessionRevocations $revocations,
        private ChosenSessionStore $store,
        private int $days,
        private string $method,
    ) {}

    /**
     * Call it once the action knows who this user is.
     *
     * @throws WrongCredentials when `endAll()` ended the sessions of this user during this request
     */
    public function start(Caller $caller, string $userId, string $deviceName = ''): NewSession
    {
        $this->refuseMisuse($userId, $deviceName);
        $this->store->refuseChangeOnce();
        $this->revocations->refuseEarlierRequest($userId, $caller->now);

        $token = BearerToken::random();
        $end = $caller->now->modify("+{$this->days} days");
        $this->stored->add($token->hash, new Session($userId, $this->method, $deviceName, $caller->now, $end));

        $fields = ['user.id' => $userId, 'client.address' => $caller->address];
        $this->transaction->afterCommit(static function () use ($fields): void {
            Log::info('authn_login_success', 'A user signed in', $fields);
            Log::info('authn_token_created', 'A session was opened', $fields);
        });

        return new NewSession($token->value, $end);
    }

    /** Such as after a new password. The transaction of the action also ends the sessions that open at this moment. */
    public function endAll(string $userId): void
    {
        $this->revocations->add($userId);
        $this->stored->removeAll($userId);
        $this->transaction->afterCommit(static function () use ($userId): void {
            Log::info('authn_token_revoked', 'The sessions of a user were ended', ['user.id' => $userId]);
        });
    }

    private function refuseMisuse(string $userId, string $deviceName): void
    {
        if ($this->method === '') {
            throw new LogicException('An action that opens a session is named ' . SignInMethod::NAMES . ' (J15).');
        }

        if ($userId === '') {
            throw new InvalidArgumentException('A session needs the identifier of its user (J38).');
        }

        if (mb_strlen($deviceName, 'UTF-8') > self::LONGEST_DEVICE_NAME) {
            throw new InvalidArgumentException(
                'A device name has 100 characters at most. Write #[Length(0, 100)] on its field (J15).',
            );
        }
    }
}
