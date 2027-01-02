<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Console\ServeCommand;
use Orbel\Console\WorkerCommand;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseCheck;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Connection\ReplicaUnavailable;
use Orbel\Persistence\Connection\ThreadConnection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Observability\ProgramPage;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServeCommandTest extends TestCase
{
    public function testShowsTheFileThatAProjectMisses(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = $base->check();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            '/nowhere/public/index.php does not exist. Create it with these lines:'
                . "\n\n" . trim((string) file_get_contents(__DIR__ . '/../Witness/public/index.php')),
        );

        self::serve($check, '/nowhere/public');
    }

    public function testSaysWhichProgramServes(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = $base->check();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run this command with frankenphp php-cli');

        self::serve($check);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsWhenTheDatabaseRefusesItsAddress(string $server): void
    {
        $base = TestDatabase::refused($server);
        $check = $base->check();

        $this->expectException(DatabaseError::class);

        self::serve($check);
    }

    /** The main database does not answer: it does not hide what is wrong with its copy. */
    public function testStopsWhenTheCopyIsTooOld(): void
    {
        Reader::ofTheLogs();
        $engine = self::createStub(Engine::class);
        $engine->method('name')->willReturn('postgresql');
        $engine->method('unsupportedReason')->willReturn('it is older than PostgreSQL 16 (D11)');
        $base = TestDatabase::unreachable();
        $copy = new Connection($engine, Metrics::ofTheProgram());
        $reads = new ReadSide($base->connection, $copy, $base->transaction);
        $migrations = Migrations::of($base->connection, TestDatabase::folder());

        $this->expectExceptionObject(new ReplicaUnavailable(
            'The copy of DATABASE_REPLICA_URL cannot be used: it is older than PostgreSQL 16 (D11).',
        ));

        self::serve(new DatabaseCheck($base->connection, $reads, $migrations));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsWhenTheCopyRefusesItsAddress(string $server): void
    {
        $check = TestDatabase::empty($server)->withCopy(TestDatabase::refused($server))->check();

        $this->expectException(ReplicaUnavailable::class);
        $this->expectExceptionMessage('The copy refuses the address of DATABASE_REPLICA_URL.');

        self::serve($check);
    }

    public function testStartsWithACopyThatDoesNotAnswer(): void
    {
        $logs = Reader::ofTheLogs();
        $check = TestDatabase::unreachable()->withCopy(TestDatabase::unreachable())->check();

        try {
            self::serve($check);
        } catch (RuntimeException $end) {
            self::assertStringContainsString('Run this command with frankenphp php-cli', $end->getMessage());
        }

        $messages = array_column($logs->lines(), 'exception.message');
        $message = $messages[1] ?? null;
        self::assertIsString($message);
        self::assertStringStartsWith('The copy of DATABASE_REPLICA_URL does not answer.', $message);
    }

    public function testStopsWhenTheSessionsMovedWithoutTheWordMigrate(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('request-order', $base, self::freePorts());
        $base->prepare('DELETE FROM session_store');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel migrate');

        $site->command('serve');
    }

    public function testStartsBeforeTheTableOfTheSessionsExists(): void
    {
        $base = TestDatabase::empty('sqlite:');

        $check = $base->check();
        $store = new ChosenSessionStore($base->transaction, $base->readSide, 'database');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run this command with frankenphp php-cli');

        self::serve($check, sessionStore: $store);
    }

    /** MySQL would count them until the server stops, in addition to the ones of its workers. */
    public function testClosesItsConnectionsBeforeTheServerTakesItsPlace(): void
    {
        apcu_clear_cache();
        $check = TestDatabase::empty('sqlite:')->withCopy(TestDatabase::empty('sqlite:'))->check();

        try {
            self::serve($check);
            self::fail('The server does not start in a test.');
        } catch (RuntimeException) {
            $text = ProgramPage::text(ThreadConnection::measure(...));
        }

        self::assertStringContainsString('db_client_connection_count{db_client_connection_state="idle"} 0', $text);
    }

    public function testRefusesAnotherWord(): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException('Write serve, or serve --with-worker (F21).'),
        );

        new WitnessSite('jobs', TestDatabase::empty('sqlite:'))->command('serve', '--worker');
    }

    public function testStopsWithItsWorkerWhenItDoesNotStart(): void
    {
        $logs = Reader::ofTheLogs();
        $port = substr(Service::closed(), 10);
        $ports = [...self::freePorts(), 'METRICS_WORKER_PORT' => $port];
        $site = new WitnessSite('jobs', TestDatabase::empty('sqlite:'), $ports);

        try {
            $site->command('serve', '--with-worker');
            self::fail('It goes on without its server.');
        } catch (RuntimeException $error) {
            self::assertSame('The server stopped by itself. The lines above say why.', $error->getMessage());
        }

        self::assertEqualsCanonicalizing(
            ['sys_startup', 'exception', 'sys_shutdown'],
            array_column($logs->lines(), 'event.name'),
        );
    }

    #[TestWith(['PORT', 'Change PORT.'])]
    #[TestWith(['METRICS_PORT', 'Change METRICS_PORT or METRICS_HOST.'])]
    public function testRefusesAPortThatAnotherServerUses(string $setting, string $advice): void
    {
        $taken = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($taken);
        $port = substr((string) stream_socket_get_name($taken, remote: false), 10);
        $site = new WitnessSite('jobs', TestDatabase::empty('sqlite:'), [...self::freePorts(), $setting => $port]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($advice);

        $site->command('serve');
    }

    /** @return array<string, string> */
    private static function freePorts(): array
    {
        return ['PORT' => substr(Service::closed(), 10), 'METRICS_PORT' => substr(Service::closed(), 10)];
    }

    private static function serve(
        DatabaseCheck $check,
        string $folder = __DIR__ . '/../Witness/public',
        ?ChosenSessionStore $sessionStore = null,
    ): void {
        $worker = static fn(): WorkerCommand => self::fail('Nobody asked for the worker.');

        $settings = new CoreSettings(self::freePorts());

        new ServeCommand($settings, $check, $folder, $sessionStore, $worker)
            ->run([], static function (): void {});
    }
}
