<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;
use LogicException;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Where the sessions are kept, and since when (J12).
 *
 * @internal
 */
final readonly class ChosenSessionStore
{
    private const string FIND = 'SELECT since FROM session_store WHERE name = ?';

    /** All the threads of a server share what they read. */
    private const int SECONDS_KEPT = 2;

    /**
     * @param Source $reads for a check that waits for no other transaction
     * @param string $name the word of SESSION_STORE
     */
    public function __construct(private Transaction $transaction, private Source $reads, private string $name) {}

    /** When the store changed, the sessions opened before are over. */
    public function note(): void
    {
        $this->transaction->run(function (): void {
            $this->transaction->lock('session_store');

            if ($this->momentIn($this->transaction) !== null) {
                return;
            }

            $this->transaction->execute('DELETE FROM session_store');
            $this->transaction->execute(
                'INSERT INTO session_store (name, since) VALUES (?, ?)',
                $this->name,
                $this->transaction->currentTime(),
            );
        });
    }

    /** The start did not check a database that was silent. */
    public function refuseChangeOnce(): void
    {
        $this->since();
    }

    /**
     * A server that was right stays so: a deployment that moves the sessions does not stop the ones that still run.
     * They see the new moment when the sessions come back.
     */
    public function since(): DateTimeImmutable
    {
        $key = "orbel:sessions-are-in:{$this->name}";
        $known = apcu_fetch($key);

        if ($known instanceof DateTimeImmutable && !apcu_add("{$key}:read", true, self::SECONDS_KEPT)) {
            return $known;
        }

        $since = $known instanceof DateTimeImmutable
            ? $this->momentIn($this->reads) ?? $known
            : $this->noted();
        apcu_store($key, $since);

        return $since;
    }

    public function refuseChange(): void
    {
        $this->noted();
    }

    private function noted(): DateTimeImmutable
    {
        return $this->momentIn($this->reads) ?? throw new LogicException(
            "SESSION_STORE is \"{$this->name}\", and the sessions were not kept there until now. "
            . 'Run: orbel migrate. Everybody will sign in again (J12).',
        );
    }

    private function momentIn(Source $source): ?DateTimeImmutable
    {
        $rows = $source->rows(Statement::of(self::FIND, [$this->name]));

        return $rows === [] ? null : $rows[0]->time('since');
    }
}
