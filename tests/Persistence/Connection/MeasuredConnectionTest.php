<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Connection\MeasuredConnection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Observability\SentSpan;
use Orbel\Tests\Observability\Traces;
use Orbel\Tests\Persistence\BusyServer;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MeasuredConnectionTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsAStatementWithoutItsValues(string $server): void
    {
        $span = self::spanOf($server, "SELECT 'zebra'");

        $database = (string) strstr($server, ':', before_needle: true);
        self::assertSame(3, $span->kind);
        self::assertSame(['db.system.name' => $database, 'db.operation.name' => 'SELECT'], $span->attributes);
        self::assertFalse($span->hasFailed);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsAStatementThatTheDatabaseRefuses(string $server): void
    {
        $span = self::spanOf($server, 'SELECT zebra');

        self::assertTrue($span->hasFailed);
        self::assertMatchesRegularExpression('/\A[0-9A-Z]{5}\z/', $span->attributes['error.type'] ?? '');
    }

    public function testShowsAStatementThatIsInterrupted(): void
    {
        $traces = Traces::ofNothingYet();
        $request = TraceContext::from('');
        $traces->tracer->begin($request);
        $measured = new MeasuredConnection(new BusyServer(), 'sqlite', Metrics::ofTheProgram(), $traces->tracer);

        try {
            $measured->run('UPDATE crates SET name = 1');
        } catch (RuntimeException) {
            $traces->tracer->end(new Span($request, 'request', SpanKind::Server, 0, 1));
        }

        self::assertSame(RuntimeException::class, $traces->sent()->span('UPDATE')->attributes['error.type'] ?? '');
    }

    public function testShowsTheStatementThatRunsWhenTheProgramStops(): void
    {
        $traces = Traces::ofNothingYet();
        $request = TraceContext::from('');
        $traces->tracer->begin($request);
        $server = new BusyServer();
        $measured = new MeasuredConnection($server, 'sqlite', Metrics::ofTheProgram(), $traces->tracer);
        $server->stop = static function () use ($measured, $traces, $request): void {
            $measured->stopWaiting();
            $traces->tracer->end(new Span($request, 'request', SpanKind::Server, 0, 1));
        };

        $measured->run('UPDATE crates SET name = 1');

        self::assertSame('_OTHER', $traces->sent()->span('UPDATE')->attributes['error.type'] ?? '');
    }

    public function testHidesTheValuesOfASlowMigration(): void
    {
        $logs = Reader::ofTheLogs();
        $server = new BusyServer();
        $server->stop = static fn() => usleep(500_000);

        new MeasuredConnection($server, 'sqlite', Metrics::ofTheProgram(), new Tracer())
            ->run("UPDATE users SET role = 'member'");

        self::assertSame(['UPDATE users SET role = …'], array_column($logs->lines(), 'db.query.text'));
    }

    /**
     * @param list<string> $statements
     * @param list<string> $names
     */
    #[TestDox('Undoes only what has begun, with $_dataName')]
    #[TestWith([['SELECT 1'], ['request', 'PRAGMA', 'BEGIN', 'SELECT', 'ROLLBACK']], 'one statement')]
    #[TestWith([[], ['request']], 'no statement')]
    public function testUndoesOnlyWhatHasBegun(array $statements, array $names): void
    {
        $traces = Traces::ofNothingYet();
        $engine = DatabaseUrl::engine('DATABASE_URL', TestDatabase::empty('sqlite:')->address, []);
        $transaction = new Transaction(new Connection($engine, Metrics::ofTheProgram(), $traces->tracer));
        $request = TraceContext::from('');
        $traces->tracer->begin($request);

        try {
            $transaction->run(static function () use ($transaction, $statements): void {
                array_map(static fn(string $sql): array => $transaction->rows(Statement::of($sql, [])), $statements);

                throw new RuntimeException('Refused.');
            });
        } catch (RuntimeException) {
            $traces->tracer->end(new Span($request, 'request', SpanKind::Server, 0, 1));
        }

        self::assertSame($names, $traces->sent()->names());
    }

    private static function spanOf(string $server, string $sql): SentSpan
    {
        $address = TestDatabase::empty($server)->address;
        $traces = Traces::ofNothingYet();
        $engine = DatabaseUrl::engine('DATABASE_URL', $address, []);
        $connection = new Connection($engine, Metrics::ofTheProgram(), $traces->tracer);
        $request = TraceContext::from('');
        $traces->tracer->begin($request);

        try {
            $connection->rows(Statement::of($sql, []));
        } catch (DatabaseError $error) {
            self::assertStringContainsString('SELECT zebra', $error->getMessage());
        } finally {
            $traces->tracer->end(new Span($request, 'request', SpanKind::Server, 0, 1));
        }

        return $traces->sent()->span('SELECT');
    }
}
