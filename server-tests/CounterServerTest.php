<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Cache\DatabaseCounter;
use Orbel\Database\Database;
use Orbel\Tests\Contracts\CounterContract;
use Override;
use PDOException;

final class CounterServerTest extends CounterContract
{
    /** What asks the server to give up on a lock after one second. */
    private const array GIVE_UP = [
        'mysql' => 'SET innodb_lock_wait_timeout = 1',
        'pgsql' => "SET lock_timeout = '1s'",
    ];

    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }

    public function testTwoMachinesNeverReadTheSameCount(): void
    {
        $other = self::open();
        $other->runScript(self::GIVE_UP[$other->driver()] ?? '');
        $second = new DatabaseCounter($other);
        self::assertSame([1, 2], [$this->counter->increment('a', 60), $second->increment('a', 60)]);

        $this->database->transaction(function () use ($second): void {
            self::assertSame(3, $this->counter->increment('a', 60));

            try {
                $second->increment('a', 60);
                self::fail('The second machine should wait for the first.');
            } catch (PDOException $error) {
                self::assertMatchesRegularExpression('/55P03|1205/', $error->getMessage());
            }
        });

        self::assertSame(4, $second->increment('a', 60));
    }
}
