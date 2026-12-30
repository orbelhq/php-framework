<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Cache\RedisClient;
use Orbel\Persistence\Reads;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Transaction;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class SessionFactory
{
    public SessionStore $stored;

    private ?RedisSessions $inRedis;

    private SessionRevocations $revocations;

    /** @param ?RedisClient $redis null when the database keeps the sessions */
    public function __construct(
        private Transaction $transaction,
        ReadSide $reads,
        ClockInterface $clock,
        private int $days,
        int $perUser,
        public ChosenSessionStore $chosenStore,
        ?RedisClient $redis,
    ) {
        $this->inRedis = $redis === null ? null : new RedisSessions($redis, $transaction, $chosenStore, $perUser);
        $this->stored = $this->inRedis ?? new SqlSessions($transaction, $reads, $perUser);
        $this->revocations = new SessionRevocations($transaction, $clock);
    }

    /** @param string $action the one that receives them: its name says how somebody signs in */
    public function sessionsFor(string $action, ?UserProvider $users): Sessions
    {
        $method = SignInMethod::of($action);

        return new Sessions(
            $this->transaction,
            $this->stored,
            $this->revocations,
            $this->chosenStore,
            $this->days,
            $method,
            $users,
        );
    }

    /** @return array<class-string, object> */
    public function coreActions(Reads $reads): array
    {
        $list = $this->inRedis === null ? new SqlSessionList($reads) : new RedisSessionList($this->inRedis);

        return [
            ListSessions::class => new ListSessions($list),
            SignOut::class => new SignOut($this->stored, $this->transaction),
            EndSession::class => new EndSession($this->stored, $this->transaction),
        ];
    }
}
