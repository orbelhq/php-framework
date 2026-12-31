<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Closure;
use Orbel\Application\Caller;
use Orbel\Security\SignIn\AccountProtection;
use Orbel\Security\WrongCredentials;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Throwable;

/** The tries on the account of one user. */
final readonly class SignInAttempts
{
    private const string ACCOUNT = 'field:ada@example.com';

    public MovingClock $clock;

    private AccountProtection $protection;

    public function __construct(private TestDatabase $database)
    {
        $this->clock = new MovingClock();
        $this->protection = new AccountProtection($database->transaction);
    }

    /** Each one comes from its own address. */
    public function fail(int $times): void
    {
        foreach (range(1, $times) as $number) {
            $this->end("198.51.100.{$number}", static fn(): never => throw new WrongCredentials());
        }
    }

    public function proveMailbox(string $email, string $address): void
    {
        $caller = new Caller($this->clock->now(), '', $address);
        $this->database->transaction->run(fn() => $this->protection->notePlace($email, $caller));
    }

    public function succeed(string $address): string
    {
        return $this->end($address, static fn(): string => 'signed in');
    }

    /**
     * @param Closure(): string $signIn
     * @return string its answer, or the class of its refusal
     */
    public function end(string $address, Closure $signIn): string
    {
        try {
            return $this->protection->around(self::ACCOUNT, new Caller($this->clock->now(), '', $address), $signIn);
        } catch (Throwable $refusal) {
            return $refusal::class;
        }
    }
}
