<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use DateTimeImmutable;
use LogicException;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/**
 * Counts for all the servers together.
 *
 * @internal
 */
final readonly class SqlCounter implements Counter
{
    private const string ADD = 'INSERT INTO rate_limits (name, total, ends_at) VALUES (?, 0, ?)';

    /** MySQL changes the columns in this order, and the first one still needs the old end. */
    private const string COUNT = 'UPDATE rate_limits SET total = CASE WHEN ends_at <= ? THEN 1 ELSE total + 1 END, '
        . 'ends_at = CASE WHEN ends_at <= ? THEN ? ELSE ends_at END WHERE name = ?';

    private const string TOTAL = 'SELECT total, ends_at FROM rate_limits WHERE name = ?';

    public function __construct(private Transaction $transaction) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('rate_limits', 'name', 'ends_at', '24 hours');
    }

    #[Override]
    public function count(Limit $limit, string $key, DateTimeImmutable $now): Quota
    {
        return $this->transaction->run(function () use ($limit, $key, $now): Quota {
            $this->add($key, $now, $now->modify("+{$limit->seconds} seconds"));
            $rows = $this->transaction->rows(Statement::of(self::TOTAL, [$key]));
            $row = $rows[0] ?? throw new LogicException('Nothing was counted.');

            return new Quota($limit, $row->integer('total'), self::secondsUntil($row, $now));
        });
    }

    /** @return Quota what one more request would receive, without counting it */
    public function look(Limit $limit, string $key, DateTimeImmutable $now): Quota
    {
        $rows = $this->transaction->run(fn(): array => $this->transaction->rows(Statement::of(self::TOTAL, [$key])));
        $isCounting = $rows !== [] && $rows[0]->time('ends_at') > $now;

        return $isCounting
            ? new Quota($limit, $rows[0]->integer('total') + 1, self::secondsUntil($rows[0], $now))
            : new Quota($limit, 1, $limit->seconds);
    }

    /**
     * Inside of a transaction. A window that began after this moment never counted it.
     *
     * @param DateTimeImmutable $now the one that `count()` received
     */
    public function takeBack(Limit $limit, string $key, DateTimeImmutable $now): void
    {
        $this->transaction->execute(
            'UPDATE rate_limits SET total = total - 1 WHERE name = ? AND ends_at <= ?',
            $key,
            $now->modify("+{$limit->seconds} seconds"),
        );
    }

    private static function secondsUntil(Row $row, DateTimeImmutable $now): int
    {
        $milliseconds = (int) $row->time('ends_at')->format('Uv') - (int) $now->format('Uv');

        return max(1, (int) ceil($milliseconds / 1_000));
    }

    private function add(string $key, DateTimeImmutable $now, DateTimeImmutable $end): void
    {
        $count = [$now, $now, $end, $key];

        if ($this->transaction->execute(self::COUNT, ...$count) > 0) {
            return;
        }

        $this->transaction->insertOrIgnore(self::ADD, $key, $end);
        $this->transaction->execute(self::COUNT, ...$count);
    }
}
