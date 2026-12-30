<?php

declare(strict_types=1);

namespace Orbel\Security;

use LogicException;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;

/**
 * Where the sessions are kept, and since when (J12).
 *
 * @internal
 */
final readonly class ChosenSessionStore
{
    private const string FIND = 'SELECT since FROM session_store WHERE name = ?';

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

            if ($this->isNotedIn($this->transaction)) {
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

    /**
     * The start did not check a database that was silent. A server that was right stays so: a deployment that moves
     * the sessions does not stop the ones that still run.
     */
    public function refuseChangeOnce(): void
    {
        $key = "orbel:sessions-are-in:{$this->name}";

        if (apcu_fetch($key) === true) {
            return;
        }

        $this->refuseChange();
        apcu_store($key, true);
    }

    public function refuseChange(): void
    {
        if (!$this->isNotedIn($this->reads)) {
            throw new LogicException(
                "SESSION_STORE is \"{$this->name}\", and the sessions were not kept there until now. "
                . 'Run: orbel migrate. Everybody will sign in again (J12).',
            );
        }
    }

    private function isNotedIn(Source $source): bool
    {
        return $source->rows(Statement::of(self::FIND, [$this->name])) !== [];
    }
}
