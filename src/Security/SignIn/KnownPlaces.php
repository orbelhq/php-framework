<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use Orbel\Application\Caller;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Limits\PartitionKey;

/**
 * Where a user signed in lately: they still sign in from there while somebody attacks their account (J5).
 *
 * @internal
 */
final readonly class KnownPlaces
{
    private const string TIME = '30 days';

    public function __construct(private Transaction $transaction) {}

    public function isKnown(string $account, Caller $caller): bool
    {
        $known = Statement::of(
            'SELECT name FROM rate_limits WHERE name = ? AND ends_at > ?',
            [self::name($account, $caller), $caller->now],
        );

        return $this->transaction->run(fn(): array => $this->transaction->rows($known)) !== [];
    }

    /** Inside of a transaction. */
    public function add(string $account, Caller $caller): void
    {
        $name = self::name($account, $caller);
        $end = $caller->now->modify('+' . self::TIME);
        $add = 'INSERT INTO rate_limits (name, total, ends_at) VALUES (?, 1, ?)';

        if (!$this->transaction->insertOrIgnore($add, $name, $end)) {
            $this->transaction->execute('UPDATE rate_limits SET ends_at = ? WHERE name = ?', $end, $name);
        }
    }

    private static function name(string $account, Caller $caller): string
    {
        return hash('sha256', "place {$account} " . PartitionKey::ip($caller->address));
    }
}
