<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Closure;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PgsqlAnswersTest extends TestCase
{
    /** More than the 1,024 that `select` accepts. */
    private const int MANY_FILES = 1_100;

    private const array SLOW = [
        'sqlite' => 'SELECT 1',
        'mysql' => 'SELECT sleep(0.2)',
        'postgresql' => 'SELECT pg_sleep(0.2)',
    ];

    /** In bytes. */
    private const int LARGE = 10_000_000;

    private const array LARGE_TEXTS = [
        'sqlite' => 'SELECT hex(zeroblob(5000000))',
        'mysql' => "SELECT repeat('0', 10000000)",
        'postgresql' => "SELECT repeat('0', 10000000)",
    ];

    private const array LONG = [
        'sqlite' => 'SELECT 1',
        'mysql' => 'SELECT sleep(3)',
        'postgresql' => 'SELECT pg_sleep(4)',
    ];

    /** PostgreSQL alone can check something at the end, which takes time. */
    private const array SLOW_COMMIT = [
        'sqlite' => 'DELETE FROM tariffs',
        'mysql' => 'DELETE FROM tariffs',
        'postgresql' => <<<'SQL'
            CREATE FUNCTION wait() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN PERFORM pg_sleep(3); RETURN NULL; END';
            CREATE CONSTRAINT TRIGGER slow AFTER INSERT ON tariffs DEFERRABLE INITIALLY DEFERRED
            FOR EACH ROW EXECUTE FUNCTION wait()
            SQL,
    ];

    #[Override]
    protected function tearDown(): void
    {
        pcntl_alarm(0);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWaitsInAProcessThatHasManyFilesOpen(string $server): void
    {
        posix_setrlimit(POSIX_RLIMIT_NOFILE, self::MANY_FILES * 2, self::MANY_FILES * 2);
        $files = array_map(static fn(): mixed => fopen('/dev/null', 'r'), range(1, self::MANY_FILES));

        $result = self::ask($server, self::SLOW);

        self::assertNotContains(false, $files);
        self::assertCount(1, $result->rows);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsALargeAnswerInLessThanTwoSeconds(string $server): void
    {
        $start = hrtime(true);

        $text = self::ask($server, self::LARGE_TEXTS)->firstColumn()[0] ?? null;

        self::assertSame(self::LARGE, is_string($text) ? strlen($text) : 0);
        self::assertLessThan(2.0, self::secondsSince($start));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotWaitForAnAnswerThatAnExceptionStopped(string $server): void
    {
        $connection = self::open($server);
        $long = self::long($server);
        self::afterOneSecond(static fn(): never => throw new RuntimeException('Stopped'));
        self::endsBadly(static fn() => $connection->query($long));
        $start = hrtime(true);

        self::endsBadly(static fn() => $connection->run('ROLLBACK'));

        self::assertLessThan(1.0, self::secondsSince($start));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testClosesAtOnceWhenItStopsWaiting(string $server): void
    {
        $connection = self::open($server);
        $long = self::long($server);
        $told = 0;
        self::afterOneSecond(static function () use ($connection, &$told): void {
            $told = hrtime(true);
            $connection->stopWaiting();
        });

        self::endsBadly(static fn() => $connection->query($long));

        self::assertLessThan(1.0, $told === 0 ? 0.0 : self::secondsSince($told));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testFreesItsLocksSoonAfterItStopsWaiting(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $long = self::long($server);
        self::afterOneSecond(static fn(): never => throw new RuntimeException('Stopped'));
        self::endsBadly(static fn() => $base->transaction->run(static function () use ($base, $long): void {
            $base->transaction->lock('crates');
            $base->transaction->rows($long);
            usleep(1_000_000);
        }));
        $start = hrtime(true);

        $other = $base->again()->transaction;
        $other->run(static fn() => $other->lock('crates'));

        self::assertLessThan(1.0, self::secondsSince($start));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsACommitWhoseAnswerNobodyWaitsFor(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $base->prepare(self::SLOW_COMMIT[$base->connection->engine->name()] ?? '');
        self::afterOneSecond(static fn(): never => throw new RuntimeException('Stopped'));
        self::endsBadly(static fn() => $base->transaction->run(static function () use ($base): void {
            $base->transaction->lock('crates');
            $base->transaction->execute("INSERT INTO tariffs (id, version) VALUES ('t1', 1)");
        }));

        $other = $base->again()->transaction;
        $other->run(static fn() => $other->lock('crates'));

        self::assertCount(1, $base->again()->connection->rows(Statement::of('SELECT id FROM tariffs', [])));
    }

    private static function open(string $server): OpenConnection
    {
        return TestDatabase::empty($server)->connection->engine->open();
    }

    /** @param array<string, string> $questions by database */
    private static function ask(string $server, array $questions): Result
    {
        $engine = TestDatabase::empty($server)->connection->engine;

        return $engine->open()->query(Statement::of($questions[$engine->name()] ?? '', []));
    }

    private static function long(string $server): Statement
    {
        return Statement::of(self::LONG[TestDatabase::empty($server)->connection->engine->name()] ?? '', []);
    }

    /** @param Closure(): void $work */
    private static function afterOneSecond(Closure $work): void
    {
        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, $work);
        pcntl_alarm(1);
    }

    /** @param Closure(): mixed $work */
    private static function endsBadly(Closure $work): void
    {
        try {
            $work();
        } catch (RuntimeException) {
            return;
        }
    }

    private static function secondsSince(int $start): float
    {
        return (hrtime(true) - $start) / 1e9;
    }
}
