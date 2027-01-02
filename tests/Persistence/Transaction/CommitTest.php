<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Transaction;

use Closure;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class CommitTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheLimitOfARequestAwayFromTheCommitOnly(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $steps = [];
        $transaction = new Transaction($base->connection, static function (Closure $commit) use (&$steps): void {
            $steps[] = 'before the commit';
            $commit();
            $steps[] = 'after the commit';
        });

        $transaction->run(static function () use ($transaction, &$steps): void {
            $transaction->tableNames();
            $transaction->afterCommit(static function () use (&$steps): void {
                $steps[] = 'what follows';
            });
            $steps[] = 'the action';
        });

        self::assertSame(['the action', 'before the commit', 'after the commit', 'what follows'], $steps);
    }
}
