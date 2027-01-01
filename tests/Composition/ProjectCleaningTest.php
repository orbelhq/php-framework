<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Orbel\Clock\SystemClock;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\ProjectCleaning;
use Orbel\Composition\ProjectDatabases;
use Orbel\Composition\ProjectStores;
use Orbel\Composition\Substitutes;
use Orbel\Config\CoreSettings;
use Orbel\Jobs\Worker\Cleaning;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Tests\Composition\Package\KeyringProject;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ProjectCleaningTest extends TestCase
{
    private const string OLD = '2026-01-01 00:00:00';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEmptiesTheTablesOfAProjectWithSessions(string $server): void
    {
        $lines = [
            'rate_limits' => "('ada', 1, '" . self::OLD . "')",
            'locks' => "('import', 'first', '" . self::OLD . "')",
            'idempotency_keys' => "('key', 'request', '{}', '" . self::OLD . "')",
            'user_sessions' => "('token', '1', 'ada', 'badge', NULL, NULL, '" . self::OLD . "', '" . self::OLD . "')",
            'pending_sign_ins' => "('token', 'ada', 'password', NULL, NULL, 0, '" . self::OLD . "')",
            'session_revocations' => "('ada', '" . self::OLD . "')",
        ];
        $base = self::baseWith($lines, 'accounts', $server);

        self::cleaning('accounts', ['DATABASE_URL' => $base->address, 'IDEMPOTENCY_STORE' => 'database'])->runWhenDue();

        self::assertSame([], self::tablesWithALine($base, array_keys($lines)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEmptiesTheCacheThatTheDatabaseKeeps(string $server): void
    {
        $base = self::baseWith(['cache' => "('price', '12', '" . self::OLD . "')"], 'cache', $server);

        self::cleaning('cache', ['DATABASE_URL' => $base->address, 'CACHE_STORE' => 'database'])->runWhenDue();

        self::assertSame([], self::tablesWithALine($base, ['cache']));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEmptiesTheKeysAndTheNoncesThatAreOver(string $server): void
    {
        $line = "('key', '1', 'ada', 'Till', '" . self::OLD . "', '" . self::OLD . "', NULL, NULL)";
        $nonce = "('nonce', '" . self::OLD . "')";
        $base = self::baseWith(['api_keys' => $line, 'signature_nonces' => $nonce], 'api-keys', $server);

        self::cleaning('api-keys', ['DATABASE_URL' => $base->address])->runWhenDue();

        self::assertSame([], self::tablesWithALine($base, ['api_keys', 'signature_nonces']));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEmptiesTheDevicesWhoseSessionIsOver(string $server): void
    {
        $line = "('token', 'ada', 'phone', 'echo', '" . self::OLD . "')";
        $base = self::baseWith(['push_devices' => $line], 'newsroom', $server);

        self::cleaning('newsroom', ['DATABASE_URL' => $base->address])->runWhenDue();

        self::assertSame([], self::tablesWithALine($base, ['push_devices']));
    }

    /** Composer remembers what it found. */
    #[RunInSeparateProcess]
    public function testEmptiesTheTableOfAPackage(): void
    {
        $folder = KeyringProject::folder();
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder);
        $line = "('k0', 'ada', '" . self::OLD . "')";
        $project->database->prepare("INSERT INTO door_keys (code, user_id, ends_at) VALUES {$line}");

        self::cleaningIn($folder, ['DATABASE_URL' => $project->database->address])->runWhenDue();

        self::assertSame(['k1'], $project->keys('code'));
    }

    /** The clock of the server that cleans can be ahead. */
    public function testKeepsANonceThatJustEnded(): void
    {
        $line = "('nonce', '" . gmdate('Y-m-d H:i:s', time() - 60) . "')";
        $base = self::baseWith(['signature_nonces' => $line], 'api-keys', 'sqlite:');

        self::cleaning('api-keys', ['DATABASE_URL' => $base->address])->runWhenDue();

        self::assertSame(['signature_nonces'], self::tablesWithALine($base, ['signature_nonces']));
    }

    public function testLeavesTheTablesThatTheProjectNoLongerActivates(): void
    {
        $line = "('key', 'request', '{}', '" . self::OLD . "')";
        $base = self::baseWith(['idempotency_keys' => $line], 'accounts', 'sqlite:');

        self::cleaning('accounts', ['DATABASE_URL' => $base->address])->runWhenDue();

        self::assertSame(['idempotency_keys'], self::tablesWithALine($base, ['idempotency_keys']));
    }

    /** @param array<string, string> $lines one for each table */
    private static function baseWith(array $lines, string $witness, string $server): TestDatabase
    {
        $base = TestDatabase::empty($server);
        $folder = new MigrationFolder(self::folder($witness), [], []);
        Migrations::of($base->connection, $folder)->run(static function (): void {});

        foreach ($lines as $table => $line) {
            $base->prepare("INSERT INTO {$table} VALUES {$line}");
        }

        return $base;
    }

    private static function folder(string $witness): string
    {
        return dirname(__DIR__) . "/Witness/{$witness}";
    }

    /** @param array<string, string> $values */
    private static function cleaning(string $witness, array $values): Cleaning
    {
        return self::cleaningIn(self::folder($witness), $values);
    }

    /** @param array<string, string> $values */
    private static function cleaningIn(string $folder, array $values): Cleaning
    {
        $settings = new CoreSettings($values);
        $project = new ProjectFolder($folder);
        $needs = new ProjectNeeds($settings, $project);

        $real = Substitutes::none(new SystemClock());
        $databases = new ProjectDatabases($settings, $project, $needs, $real, new Tracer());
        $stores = new ProjectStores($settings, $project, $databases->transaction, $real);

        return new ProjectCleaning($needs, $databases, $stores)->cleaning();
    }

    /**
     * @param list<literal-string> $tables
     * @return list<string>
     */
    private static function tablesWithALine(TestDatabase $base, array $tables): array
    {
        return array_values(array_filter(
            $tables,
            static fn(string $table): bool => $base->reads()->rows("SELECT 1 FROM {$table}") !== [],
        ));
    }
}
