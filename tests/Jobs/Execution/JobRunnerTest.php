<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Execution;

use Closure;
use Fiber;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\JobCalls;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Listen;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class JobRunnerTest extends TestCase
{
    private const array LIMIT = [
        'sqlite' => "SELECT 'none' AS seen",
        'mysql' => 'SELECT CAST(@@max_execution_time AS CHAR) AS seen',
        'postgresql' => "SELECT current_setting('statement_timeout') AS seen",
    ];

    private const array ISOLATION = [
        'sqlite' => "SELECT 'serializable' AS seen",
        'mysql' => 'SELECT trx_isolation_level AS seen FROM information_schema.innodb_trx '
            . 'WHERE trx_mysql_thread_id = CONNECTION_ID()',
        'postgresql' => "SELECT current_setting('transaction_isolation') AS seen",
    ];

    private const array WAIT = [
        'sqlite' => 'SELECT 1 AS done',
        'mysql' => 'SELECT sleep(5) AS done',
        'postgresql' => 'SELECT pg_sleep(5) IS NULL AS done',
    ];

    #[Override]
    protected function tearDown(): void
    {
        pcntl_alarm(0);
        Children::leaveTheSignals();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesTheTransactionToAnActionThatAsksForNone(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $wasOpen = true;
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->outsideTransaction(),
            static function () use ($base, &$wasOpen): void {
                $wasOpen = $base->transaction->isOpen;
            },
        );
        $workshop->record('b1');

        $workshop->work();

        self::assertFalse($wasOpen);
        self::assertSame([], $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesNothingWhenAnotherWorkerTookTheJobInTheMeantime(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $sales = 0;
        $workshop = Workshop::selling($base, static function () use (&$sales): void {
            ++$sales;
        });
        $workshop->record('b1');
        $job = $workshop->take();
        $base->prepare('UPDATE background_jobs SET attempts = 2');

        $isDone = $workshop->runner()->run($workshop->firstAction(), $job);

        self::assertSame([false, 0], [$isDone, $sales]);
        self::assertCount(1, $workshop->jobs());
    }

    public function testLimitsTheCallsOfTheActionToItsOwnTime(): void
    {
        $callTime = new CallTime();
        $left = 0;
        $workshop = Workshop::sellingWith(
            TestDatabase::withCrates('sqlite:'),
            static fn(Listen $listener): Listen => $listener->timeout('5 minutes'),
            static function () use ($callTime, &$left): void {
                $left = intdiv($callTime->end(900) - hrtime(true), 1_000_000_000);
            },
        );
        $workshop->record('b1');

        $workshop->runner($callTime)->run($workshop->firstAction(), $workshop->take());

        self::assertEqualsWithDelta(299, $left, 1);
    }

    public function testNumbersTheCallsOfTheActionAfterItsJob(): void
    {
        $calls = new JobCalls();
        $post = new HttpRequest(Service::client(), 'POST');
        $number = static fn(): string => $calls->numbered($post, 'pay:443')->header('Idempotency-Key');
        $given = '';
        $workshop = Workshop::selling(
            TestDatabase::withCrates('sqlite:'),
            static function () use ($number, &$given): void {
                $given = $number();
            },
        );
        $workshop->record('b1');
        $job = $workshop->take();

        $workshop->runner(jobCalls: $calls)->run($workshop->firstAction(), $job);

        self::assertSame($calls->during($job->id, $number), $given);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesItsTimeToTheStatementsOfTheAction(string $server): void
    {
        $limit = self::seenByTheAction(
            $server,
            self::LIMIT,
            static fn(Listen $listener): Listen => $listener->timeout('5 minutes'),
        );

        self::assertContains($limit, ['300000', '5min', 'none']);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesTheIsolationOfTheListenerToTheAction(string $server): void
    {
        $isolation = self::seenByTheAction(
            $server,
            self::ISOLATION,
            static fn(Listen $listener): Listen => $listener->serializable(),
        );

        self::assertSame('serializable', strtolower($isolation));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsAStatementThatLastsLongerThanTheJob(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $sql = self::WAIT[$base->connection->engine->name()] ?? '';
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->timeout('1 second'),
            static function () use ($base, $sql): void {
                $base->transaction->rows(Statement::of($sql, []));
                usleep(1_500_000);
            },
        );
        $workshop->record('b1');
        $start = hrtime(true);

        $workshop->work(self::listening());

        self::assertLessThan(3_000_000_000, hrtime(true) - $start);
        self::assertSame(1, $workshop->firstJob()->integer('failures'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetsTheTransactionThatAnInterruptionLeftOpen(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $isDeleting = new Fiber(static fn() => $base->transaction->run(static function () use ($base): void {
            $base->transaction->execute('DELETE FROM background_jobs');
            Fiber::suspend();
        }));
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->outsideTransaction(),
            static function () use ($isDeleting): void {
                $isDeleting->start();
                posix_kill(posix_getpid(), SIGALRM);
            },
        );
        $workshop->record('b1');

        $workshop->work(self::listening());

        self::assertSame(1, $workshop->firstJob()->integer('failures'));
    }

    /**
     * @param array<string, string> $statements what to ask to each type of database
     * @param Closure(Listen): Listen $choose
     */
    private static function seenByTheAction(string $server, array $statements, Closure $choose): string
    {
        $base = TestDatabase::withCrates($server);
        $sql = $statements[$base->connection->engine->name()] ?? '';
        $seen = '';
        $workshop = Workshop::sellingWith($base, $choose, static function () use ($base, $sql, &$seen): void {
            $seen = array_first($base->transaction->rows(Statement::of($sql, [])))?->text('seen') ?? '';
        });
        $workshop->record('b1');

        $workshop->runner()->run($workshop->firstAction(), $workshop->take());

        return $seen;
    }

    private static function listening(): WorkerSignals
    {
        $signals = new WorkerSignals();
        $signals->listen();

        return $signals;
    }
}
