<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use Closure;
use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\PartitionKey;
use Orbel\Security\Limits\SqlCounter;
use Orbel\Security\WrongCredentials;
use Throwable;

/**
 * An account accepts a number of wrong passwords, from all the addresses together (J5).
 *
 * @internal
 */
final readonly class AccountProtection
{
    private const string WRONG_PASSWORDS = '100 per day';

    private SqlCounter $counter;

    private KnownPlaces $places;

    private Limit $limit;

    public function __construct(private Transaction $transaction)
    {
        $this->limit = Limit::read(self::WRONG_PASSWORDS, ['user']);
        $this->counter = new SqlCounter($transaction);
        $this->places = new KnownPlaces($transaction);
    }

    /**
     * @template T
     * @param string $user what the caller sent to say who it is: this user may not exist
     * @param Closure(): T $signIn
     * @return T
     */
    public function around(string $user, Caller $caller, Closure $signIn): mixed
    {
        $account = self::name($user);
        $this->countBefore($account, $caller);

        try {
            $answer = $signIn();
        } catch (WrongCredentials $error) {
            Log::warn('authn_login_fail', 'Somebody could not sign in', ['client.address' => $caller->address]);

            throw $error;
        } catch (Throwable $error) {
            $this->storeOrLog(fn() => $this->counter->takeBack($this->limit, $account, $caller->now));

            throw $error;
        }

        $this->storeOrLog(function () use ($account, $caller): void {
            $this->counter->takeBack($this->limit, $account, $caller->now);
            $this->places->add($account, $caller);
        });

        return $answer;
    }

    /** The mailbox of this user proves as much as a sign in. Inside of a transaction. */
    public function notePlace(string $email, Caller $caller): void
    {
        $this->places->add(self::name(PartitionKey::field($email)), $caller);
    }

    private static function name(string $user): string
    {
        return hash('sha256', "account {$user}");
    }

    /** Each try counts as wrong until its end, so many tries at once do not go over the limit. */
    private function countBefore(string $account, Caller $caller): void
    {
        $quota = $this->counter->count($this->limit, $account, $caller->now);

        if ($quota->isExceeded() && !$this->places->isKnown($account, $caller)) {
            throw new AccountProtected($quota->secondsLeft);
        }
    }

    /**
     * The action has ended, so its answer does not change any more.
     *
     * @param Closure(): void $work
     */
    private function storeOrLog(Closure $work): void
    {
        try {
            $this->transaction->run($work);
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }
}
