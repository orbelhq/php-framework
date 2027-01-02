<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Console\ServeCommand;
use Orbel\Console\WorkerCommand;
use Orbel\Persistence\Connection\DatabaseCheck;
use Orbel\Persistence\DatabaseError;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Tests\Http\Client\Service;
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
