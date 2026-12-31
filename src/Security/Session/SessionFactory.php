<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Redis\RedisClient;
use Orbel\Security\AccountParts;
use Orbel\Security\Sessions;
use Orbel\Security\SignIn\FinishSignIn;
use Orbel\Security\SignIn\Mfa;
use Orbel\Security\SignIn\MfaEnrollments;
use Orbel\Security\SignIn\NewPasswords;
use Orbel\Security\SignIn\SecondProofs;
use Orbel\Security\UserProvider;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class SessionFactory
{
    public SessionStore $stored;

    private ?RedisSessions $inRedis;

    private SessionRevocations $revocations;

    /** None when the project asks no second proof. */
    public ?SecondProofs $secondProofs;

    /**
     * @param ?RedisClient $redis null when the database keeps the sessions
     * @param ?Mfa $mfa null when the project asks no second proof
     */
    public function __construct(
        private Transaction $transaction,
        ReadSide $reads,
        ClockInterface $clock,
        private SessionLimits $limits,
        public ChosenSessionStore $chosenStore,
        ?RedisClient $redis,
        ?Mfa $mfa,
    ) {
        $this->inRedis = $redis === null
            ? null
            : new RedisSessions($redis, $transaction, $chosenStore, $limits->perUser, $mfa?->openers());
        $this->stored = $this->inRedis ?? new SqlSessions($transaction, $reads, $limits->perUser, $mfa?->openers());
        $this->revocations = new SessionRevocations($transaction, $clock);
        $this->secondProofs = $mfa === null
            ? null
            : new SecondProofs($transaction, $mfa, new MfaEnrollments($transaction));
    }

    /** @param string $action the one that receives them: its name says how somebody signs in */
    public function sessionsFor(string $action, ?UserProvider $users, AccountParts $parts): Sessions
    {
        $access = $this->access($parts);

        return new Sessions($this->opener($users, $access), $access, $this->secondProofs, $action);
    }

    /** @return array<class-string, object> what the address of the second proof does, in a project that asks one */
    public function secondProofAction(?UserProvider $users, AccountParts $parts): array
    {
        return $this->secondProofs === null ? [] : [
            FinishSignIn::class => new FinishSignIn(
                $this->transaction,
                $this->secondProofs,
                $this->opener($users, $this->access($parts)),
            ),
        ];
    }

    /** @return array<class-string, object> */
    public function coreActions(Reads $reads): array
    {
        $list = $this->inRedis === null
            ? new SqlSessionList($reads, $this->secondProofs?->mfa->openers())
            : new RedisSessionList($this->inRedis);

        return [
            ListSessions::class => new ListSessions($list),
            SignOut::class => new SignOut($this->stored, $this->transaction),
            EndSession::class => new EndSession($this->stored, $this->transaction),
        ];
    }

    private function access(AccountParts $parts): OpenAccess
    {
        return new OpenAccess($this->transaction, $this->stored, $this->revocations, $this->secondProofs, $parts);
    }

    private function opener(?UserProvider $users, OpenAccess $access): SessionOpener
    {
        return new SessionOpener(
            $this->transaction,
            $this->stored,
            $this->revocations,
            $this->chosenStore,
            new MfaEnrollments($this->transaction),
            $this->limits->days,
            $users === null ? null : new NewPasswords($users, $access),
        );
    }
}
