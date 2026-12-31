<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use APCUIterator;
use Closure;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Connection\ThreadConnection;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Observability\ProgramPage;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;

final class ThreadConnectionTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testIsNotThereBeforeItsFirstStatement(): void
    {
        self::connection();

        self::assertSame(['idle' => 0, 'used' => 0], self::counts());
    }

    public function testIsIdleAfterAStatement(): void
    {
        $connection = self::connection();
        $connection->read(Statement::of('SELECT 1', []));

        self::assertSame(['idle' => 1, 'used' => 0], self::counts());
    }

    public function testIsUsedUntilTheEndOfATransaction(): void
    {
        $connection = self::connection();
        $connection->begin(Isolation::ReadCommitted);
        $connection->rows(Statement::of('SELECT 1', []));
        $during = self::counts();
        $connection->commit();

        self::assertSame([['idle' => 0, 'used' => 1], ['idle' => 1, 'used' => 0]], [$during, self::counts()]);
    }

    public function testIsIdleOnceTheTransactionIsUndone(): void
    {
        $connection = self::connection();
        $connection->begin(Isolation::ReadCommitted);
        $connection->rollBack();

        self::assertSame(['idle' => 1, 'used' => 0], self::counts());
    }

    public function testIsUsedDuringAStatement(): void
    {
        $held = new ThreadConnection(Metrics::ofTheProgram());
        $held->take($this->anotherServer());

        self::assertSame(['idle' => 0, 'used' => 1], self::counts());
    }

    public function testLeavesWithTheRequestThatStopped(): void
    {
        $connection = self::connection();
        $connection->begin(Isolation::ReadCommitted);
        $connection->stopWaiting();

        self::assertSame(['idle' => 0, 'used' => 0], self::counts());
    }

    public function testIsIdleAgainInTheNextRequest(): void
    {
        $connection = self::connection();
        $connection->begin(Isolation::ReadCommitted);
        $connection->stopWaiting();
        $connection->read(Statement::of('SELECT 1', []));

        self::assertSame(['idle' => 1, 'used' => 0], self::counts());
    }

    public function testLeavesWithTheProcessThatWasKilled(): void
    {
        $killed = Children::start(static function (): void {
            self::connection()->read(Statement::of('SELECT 1', []));
        });
        Children::waitForEnd($killed);

        self::assertSame(['idle' => 0, 'used' => 0], self::counts());
        self::assertSame(0, new APCUIterator('/orbel:connection:/')->getTotalCount());
    }

    public function testCountsEachProcessThatCopiesTheSameConnection(): void
    {
        $connection = self::connection();
        $other = Children::start(static function () use ($connection): void {
            $connection->read(Statement::of('SELECT 1', []));
            usleep(600_000);
        });
        $connection->read(Statement::of('SELECT 1', []));
        usleep(300_000);
        $counts = self::counts();
        Children::waitForEnd($other);

        self::assertSame(['idle' => 2, 'used' => 0], $counts);
    }

    public function testMeasuresOneWaitForATransactionAndForEachReadOutsideOfIt(): void
    {
        $connection = self::connection();
        $connection->begin(Isolation::ReadCommitted);
        $connection->rows(Statement::of('SELECT 1', []));
        $connection->rows(Statement::of('SELECT 2', []));
        $connection->commit();
        $connection->read(Statement::of('SELECT 3', []));

        self::assertStringContainsString("db_client_connection_wait_time_seconds_count 2\n", ProgramPage::text());
    }

    public function testMeasuresTheTimeToOpen(): void
    {
        $open = $this->anotherServer();
        $slowly = static function () use ($open): OpenConnection {
            usleep(60_000);

            return $open();
        };

        new ThreadConnection(Metrics::ofTheProgram())->take($slowly);

        $text = ProgramPage::text();
        self::assertStringContainsString("wait_time_seconds_bucket{le=\"0.05\"} 0\n", $text);
        self::assertStringContainsString("wait_time_seconds_bucket{le=\"0.25\"} 1\n", $text);
    }

    private static function connection(): Connection
    {
        $address = TestDatabase::empty('sqlite:')->address;

        return new Connection(DatabaseUrl::engine('DATABASE_URL', $address, []), Metrics::ofTheProgram());
    }

    /** @return Closure(): OpenConnection */
    private function anotherServer(): Closure
    {
        $server = self::createStub(OpenConnection::class);

        return static fn(): OpenConnection => $server;
    }

    /** @return array<string, int> */
    private static function counts(): array
    {
        $text = ProgramPage::text(ThreadConnection::measure(...));
        preg_match_all('/^db_client_connection_count\{db_client_connection_state="(\w+)"\} (\d+)$/m', $text, $found);

        return array_map(intval(...), array_combine($found[1], $found[2]));
    }
}
