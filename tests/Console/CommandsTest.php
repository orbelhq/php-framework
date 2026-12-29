<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Orbel\CompositionRoot;
use Orbel\Config\Settings;
use Orbel\Console\Commands;
use Orbel\Discovery\ProjectFolder;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;

final class CommandsTest extends TestCase
{
    private const int DONE = 0;

    private const int REFUSED = 1;

    private const int UNKNOWN = 2;

    private string $address = '';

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

    public function testSavesTheDatabaseThenBringsItBack(): void
    {
        $folder = sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6));
        $this->expectOutputRegex('/is written and checked\..*The database is back\./s');
        $this->start('migrate');

        self::assertSame(self::DONE, $this->start('backup', $folder));
        unlink(substr($this->address, strlen('sqlite:')));
        self::assertSame(self::DONE, $this->start('restore', implode('', (array) glob("{$folder}/*.db"))));
        self::assertSame(self::DONE, $this->start('feature'));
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
        $code = 'require "vendor/autoload.php"; Orbel\Orbel::command("tests/Witness");';
        $command = [PHP_BINARY, '-r', $code, 'backup', sys_get_temp_dir()];
        $address = ['DATABASE_URL' => 'sqlite:' . __FILE__];

        $program = proc_open($command, [2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $address);

        self::assertIsResource($program);
        $said = (string) stream_get_contents($pipes[2] ?? self::fail('It has no output.'));
        self::assertStringContainsString('file is not a database', $said);
    }

    private function start(string ...$words): int
    {
        $settings = new Settings(['DATABASE_URL' => $this->address]);
        $project = new ProjectFolder((string) realpath(__DIR__ . '/../Witness'));
        $commands = CompositionRoot::commands($settings, $project);

        return new Commands($settings->logger(...), $commands)->run(array_values($words));
    }
}
