<?php

declare(strict_types=1);

namespace Orbel\Tests\Lock;

use Orbel\Lock\LockTaken;
use Orbel\Lock\RedisLocks;
use Orbel\Tests\Redis\TestRedis;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RedisLocksTest extends TestCase
{
    public function testRefusesALockThatIsTaken(): void
    {
        $redis = TestRedis::empty();
        new RedisLocks($redis->client())->take('import', 'first', 60);

        $this->expectException(LockTaken::class);
        $this->expectExceptionMessage('Another program does "import" now.');

        new RedisLocks($redis->client())->take('import', 'second', 60);
    }

    public function testEndsByItself(): void
    {
        $redis = TestRedis::empty();

        new RedisLocks($redis->client())->take('import', 'killed', 60);

        self::assertEqualsWithDelta(60, $redis->lives()['lock:import'] ?? 0, 1);
    }

    public function testIsFreeAfterItsRelease(): void
    {
        $redis = TestRedis::empty();
        $locks = new RedisLocks($redis->client());
        $locks->take('import', 'first', 60);

        $locks->release('import', 'first');

        self::assertSame([], $redis->lives());
    }

    public function testKeepsTheLockOfTheNextOwner(): void
    {
        $redis = TestRedis::empty();
        $locks = new RedisLocks($redis->client());
        $locks->take('import', 'second', 60);

        $locks->release('import', 'first');

        self::assertSame('second', $redis->server->get('lock:import'));
    }

    /** @param array<string, string> $expected */
    #[TestWith(['first', ['import' => 'first']], 'the lock becomes a value')]
    #[TestWith(['second', ['lock:import' => 'first']], 'another owner changes nothing')]
    #[TestWith(['first', ['import' => 'an answer'], 'an answer'], 'a value stays')]
    public function testTurnsOnlyItsLockIntoAValue(string $owner, array $expected, string $kept = ''): void
    {
        $redis = TestRedis::empty();
        $locks = new RedisLocks($redis->client());
        $locks->take('import', 'first', 60);

        if ($kept !== '') {
            $redis->server->set('import', $kept);
        }

        $locks->turnIntoValue('import', $owner, 90);

        $names = array_keys($redis->lives());
        self::assertSame($expected, array_combine($names, array_map($redis->server->get(...), $names)));
    }

    public function testLeavesNoLockThatRedisTakesLater(): void
    {
        $redis = TestRedis::empty();
        $locks = new RedisLocks($redis->client());
        $locks->take('export', 'first', 60);
        $redis->isFrozen(seconds: 1.3);

        try {
            $locks->take('import', 'refused', 3_600);
            self::fail('A frozen Redis gives a lock.');
        } catch (LockTaken) {
            self::assertLessThanOrEqual(1, $redis->lives()['lock:import'] ?? 0);
        }
    }

    public function testRefusesEachLockWhenRedisIsSilent(): void
    {
        $this->expectException(LockTaken::class);
        $this->expectExceptionMessage('Nobody can say whether another program does "import" now.');

        new RedisLocks(TestRedis::closed())->take('import', 'first', 60);
    }
}
