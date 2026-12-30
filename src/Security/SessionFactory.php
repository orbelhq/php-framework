<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Persistence\Reads;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Transaction;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class SessionFactory
{
    public SqlSessions $stored;

    private SessionRevocations $revocations;

    public function __construct(
        private Transaction $transaction,
        ReadSide $reads,
        ClockInterface $clock,
        private int $days,
        int $perUser,
        public ChosenSessionStore $chosenStore,
    ) {
        $this->stored = new SqlSessions($transaction, $reads, $perUser);
        $this->revocations = new SessionRevocations($transaction, $clock);
    }

    /** @param string $action the one that receives them: its name says how somebody signs in */
    public function sessionsFor(string $action): Sessions
    {
        $method = SignInMethod::of($action);

        return new Sessions(
            $this->transaction,
            $this->stored,
            $this->revocations,
            $this->chosenStore,
            $this->days,
            $method,
        );
    }

    /** @return array<class-string, object> */
    public function coreActions(Reads $reads): array
    {
        return [
            ListSessions::class => new ListSessions($reads),
            SignOut::class => new SignOut($this->stored, $this->transaction),
            EndSession::class => new EndSession($this->stored, $this->transaction),
        ];
    }
}
