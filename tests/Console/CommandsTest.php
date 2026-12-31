<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Console\Commands;
use Orbel\Tests\NewProject;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CommandsTest extends TestCase
{
    private const int DONE = 0;

    private const int REFUSED = 1;

    private const int UNKNOWN = 2;

    private string $address = '';

    private string $sessionDays = '1';

    private string $project = __DIR__ . '/../Witness';

    #[Override]
    protected function setUp(): void
    {
        $this->address = TestDatabase::empty('sqlite:')->address;
    }

    public function testCreatesTheTables(): void
    {
        $this->expectOutputRegex('/_create_parcels\.sql is applied\.\n.*The tables are up to date\.\n\z/s');

        self::assertSame(self::DONE, $this->start('migrate'));
    }

    public function testChangesAFeatureOnceTheTablesAreThere(): void
    {
        $this->expectOutputRegex('/: off/');

        self::assertSame(self::REFUSED, $this->start('feature'));
        $this->start('migrate');
        self::assertSame(self::DONE, $this->start('feature', 'preview', 'off'));
    }

    public function testRunsAnActionOnceTheTablesAreThere(): void
    {
        $this->expectOutputRegex('/\A((?!new).)*up to date\.\n\{"version":"new"}\n\z/s');

        self::assertSame(self::REFUSED, $this->start('run', 'GetNewVersion'));
        $this->start('migrate');
        self::assertSame(self::DONE, $this->start('run', 'GetNewVersion'));
    }

    public function testSavesTheDatabaseThenBringsItBack(): void
    {
        $this->project = NewProject::empty();
        $isBack = 'The database is back. Start the word migrate next.';
        $this->expectOutputRegex("/ is written and checked\\..*{$isBack}\nThe tables are up to date\\.\n\\z/s");
        $this->start('migrate');

        self::assertSame(self::DONE, $this->start('backup'));
        unlink(substr($this->address, strlen('sqlite:')));
        $copy = basename(implode('', (array) glob("{$this->project}/backups/*.db")));
        self::assertSame(self::DONE, $this->start('restore', $copy));
        self::assertSame(self::DONE, $this->start('migrate'));
    }

    #[TestWith(['migrate'])]
    #[TestWith(['feature'])]
    #[TestWith(['run', 'GetNewVersion'])]
    public function testStartsNothingWithAWrongSetting(string ...$words): void
    {
        $this->expectOutputRegex('/up to date/');
        $this->start('migrate');
        $this->sessionDays = '0';

        self::assertSame(self::REFUSED, $this->start(...$words));
    }

    #[TestDox('Migrate refuses a wrong $name')]
    #[TestWith(['ALLOWED_ORIGINS', '*'])]
    #[TestWith(['DATABASE_REPLICA_URL', 'nowhere'])]
    #[TestWith(['TRUSTED_PROXIES', 'nowhere'])]
    public function testRefusesEachWrongSetting(string $name, string $value): void
    {
        $given = ['DATABASE_URL' => $this->address, 'TRUSTED_PROXIES' => 'none', $name => $value];
        $commands = CompositionRoot::commands(new CoreSettings($given), new ProjectFolder(__DIR__ . '/../Witness'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($name);

        ($commands['migrate'] ?? self::fail('No command.'))();
    }

    public function testSaysAMisspelledNameBeforeItRefusesWhatIsMissing(): void
    {
        $logs = Reader::ofTheLogs();
        $settings = new CoreSettings(['DATABSE_URL' => 'sqlite:data/app.db']);
        $commands = CompositionRoot::commands($settings, new ProjectFolder(__DIR__ . '/../Witness'));

        try {
            ($commands['migrate'] ?? self::fail('No command.'))();
            self::fail('Nothing is refused.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringStartsWith('DATABASE_URL is missing', $refusal->getMessage());
        }

        self::assertSame(['DATABASE_URL'], array_column($logs->lines(), 'setting.expected'));
    }

    public function testRefusesAWordThatItDoesNotKnow(): void
    {
        self::assertSame(self::UNKNOWN, $this->start('migrates'));
        self::assertSame(self::UNKNOWN, $this->start());
    }

    public function testNamesItsWordsBeforeTheProjectHasASetting(): void
    {
        $this->address = '';

        self::assertSame(self::UNKNOWN, $this->start('help'));
    }

    public function testRefusesADatabaseThatDoesNotAnswer(): void
    {
        $this->address = TestDatabase::unreachable()->address;

        self::assertSame(self::REFUSED, $this->start('migrate'));
    }

    public function testSaysInTheTerminalWhyTheBackupFailed(): void
    {
        $code = 'require "vendor/autoload.php"; Orbel\Orbel::command("' . NewProject::empty() . '");';
        $command = [PHP_BINARY, '-r', $code, 'backup'];
        $address = ['DATABASE_URL' => 'sqlite:' . __FILE__, 'TRUSTED_PROXIES' => 'none'];

        $program = proc_open($command, [2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $address);

        self::assertIsResource($program);
        $said = (string) stream_get_contents($pipes[2] ?? self::fail('It has no output.'));
        self::assertStringContainsString('file is not a database', $said);
    }

    #[TestWith(['serve'])]
    #[TestWith(['worker'])]
    public function testRefusesToSendTheFailuresToAPrivateAddress(string $word): void
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'ENVIRONMENT' => 'local',
            'SENTRY_DSN' => 'https://k1@10.0.0.7/42',
        ]);
        $commands = CompositionRoot::commands($settings, new ProjectFolder(NewProject::empty()));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ALLOWED_PRIVATE_HOSTS');

        ($commands[$word] ?? self::fail('The word is missing.'))();
    }

    private function start(string ...$words): int
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => $this->address,
            'ENVIRONMENT' => 'local',
            'SESSION_DAYS' => $this->sessionDays,
        ]);
        $project = new ProjectFolder((string) realpath($this->project));
        $commands = CompositionRoot::commands($settings, $project);

        return new Commands($settings->observation->logger(...), $commands)->run(array_values($words));
    }
}
