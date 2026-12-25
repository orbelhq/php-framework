<?php

declare(strict_types=1);

namespace Orbel\ServerTests\Postgres;

use Closure;
use Orbel\Database\CheckedConnection;
use Orbel\Database\Database;
use Orbel\Database\PostgresDriver;
use Orbel\Database\PostgresLink;
use Orbel\Tests\Fixtures\Relay;
use Orbel\Tests\Fixtures\ServerAddress;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A server that stops to answer, as one whose disk or machine is frozen: its connections stay open.
 */
final class FrozenServerTest extends TestCase
{
    private Relay $relay;

    /** @var array<string, string> */
    private array $settings;

    #[Override]
    protected function setUp(): void
    {
        $server = ServerAddress::settings();
        $this->relay = new Relay(($server['host'] ?? '') . ':' . ($server['port'] ?? ''));
        $here = ['host' => '127.0.0.1', 'port' => (string) $this->relay->port, 'connect_timeout' => '2'];
        $this->settings = [...$server, ...$here];
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->relay->stop();
    }

    /**
     * The long one does not fit in the buffers of the network: a part of it never leaves.
     */
    #[TestWith([1])]
    #[TestWith([20_000_000])]
    public function testAStatementIsGivenUpInTime(int $length): void
    {
        $driver = new PostgresDriver(PostgresLink::open($this->settings), 1);
        $driver->begin();
        $this->relay->freeze();
        $start = hrtime(true);

        self::assertSame('SQLSTATE[HY000]: The server did not answer in time.', self::failure(
            static fn(): array => $driver->select('SELECT ?', [str_repeat('a', $length)]),
        ));
        self::assertFalse($driver->inTransaction());
        self::assertSame('SQLSTATE[HY000]: The connection is closed.', self::failure(
            static fn(): array => $driver->select('SELECT 1', []),
        ));
        unset($driver);
        self::assertEqualsWithDelta(2.5, (hrtime(true) - $start) / 1_000_000_000, 1.6);
    }

    public function testTheTimeOfAConnectionFollowsItsLimit(): void
    {
        $driver = new PostgresDriver(PostgresLink::open($this->settings), 60);
        $driver->limit(7, 1);
        $limit = $driver->select("SELECT current_setting('statement_timeout') AS seconds", []);
        self::assertSame([['seconds' => '7s']], $limit);
        $this->relay->freeze();
        $start = hrtime(true);

        self::failure(static fn(): array => $driver->select('SELECT 1', []));
        self::assertEqualsWithDelta(2.5, (hrtime(true) - $start) / 1_000_000_000, 1.6);
    }

    public function testAnotherConnectionServesOnceTheServerAnswersAgain(): void
    {
        $database = new Database(new CheckedConnection(
            fn(): PostgresDriver => new PostgresDriver(PostgresLink::open($this->settings), 1),
        ));
        $select = static fn(): array => $database->select('SELECT 1 AS one');
        $select();
        $this->relay->freeze();
        self::assertStringContainsString('did not answer in time', self::failure($select));
        $database->recheck();
        $start = hrtime(true);

        self::assertMatchesRegularExpression('/^SQLSTATE\[08006\]: .+timeout expired/s', self::failure($select));
        self::assertEqualsWithDelta(3.5, (hrtime(true) - $start) / 1_000_000_000, 1.6);
        $this->relay->thaw();
        self::assertSame([['one' => 1]], $select());
    }

    /**
     * PHP would wait for the answer to free the connection.
     */
    #[TestWith(['exit'])]
    #[TestWith(['memory'])]
    public function testAPhpThatStopsLeavesTheAnswerThatItAwaits(string $way): void
    {
        $start = hrtime(true);
        $silent = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $settings = ['POSTGRES_URL' => (string) getenv('POSTGRES_URL'), 'STOPPED_BY' => $way];
        $process = proc_open([PHP_BINARY, __DIR__ . '/stopped-php.php'], $silent, $pipes, env_vars: $settings);

        self::assertSame(255, is_resource($process) ? proc_close($process) : null);
        self::assertLessThan(10, (hrtime(true) - $start) / 1_000_000_000);
    }

    public function testAConnectionThatBreaksIsLost(): void
    {
        $driver = new PostgresDriver(PostgresLink::open($this->settings), 60);
        $driver->select('SELECT 1', []);
        $this->relay->stop();
        $start = hrtime(true);

        foreach ([1, 2] as $_) {
            self::assertStringStartsWith('SQLSTATE[HY000]: ', self::failure(
                static fn(): array => $driver->select('SELECT 1', []),
            ));
        }

        self::assertFalse($driver->inTransaction());
        self::assertLessThan(4, (hrtime(true) - $start) / 1_000_000_000);
    }

    /**
     * @param Closure(): mixed $statement
     */
    private static function failure(Closure $statement): string
    {
        try {
            $statement();
        } catch (PDOException $error) {
            return $error->getMessage();
        }

        return '';
    }
}
