<?php

declare(strict_types=1);

namespace Orbel\Tests\Package;

use LogicException;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Steps;
use Orbel\Package\Packages;
use Orbel\Package\Services;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Persistence\Row;
use Orbel\Security\Sessions;
use Orbel\Tests\NewProject;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Package\Keyring\KeyringPackage;
use Orbel\Tests\Package\Keyring\KeyTable;
use Orbel\Tests\Package\Keyring\SignInWithKey;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\SessionCounter;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use stdClass;

/** Composer remembers what it found, so each test has its own process. */
#[RunTestsInSeparateProcesses]
final class PackagesTest extends TestCase
{
    private const string FILE = 'src/Shop/EntryPoints/Keyrings.php';

    public function testAddsATableAnAddressAndAWayToSignIn(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        Reader::ofTheLogs();
        $root = self::rootWithTheTables(TestDatabase::empty('sqlite:'));

        $opened = self::post($root, '/v1/key-sessions', '{"door": "front", "code": "k1"}');

        self::assertSame(201, $opened->status);
        self::assertStringContainsString('"token":', $opened->content);
    }

    public function testNamesTheWayToSignInAsTheActionOfThePackage(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        Reader::ofTheLogs();
        $database = TestDatabase::empty('sqlite:');
        $root = self::rootWithTheTables($database);

        self::post($root, '/v1/key-sessions', '{"door": "front", "code": "k1"}');

        $sessions = $database->reads()->rows('SELECT method FROM user_sessions');
        self::assertSame(['key'], array_map(static fn(Row $row): string => $row->text('method'), $sessions));
    }

    public function testAsksASecondProofBeforeTheSession(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        Reader::ofTheLogs();
        $root = self::rootWithTheTables(TestDatabase::empty('sqlite:'), 'KeyringsWithMfa.php');

        $waiting = self::post($root, '/v1/key-sessions', '{"door": "front", "code": "k1"}');
        preg_match('/"mfaToken":"([^"]+)"/', $waiting->content, $found);
        $opened = self::post($root, '/v1/mfa-sessions', json_encode([
            'mfaToken' => $found[1] ?? '',
            'code' => '123456',
        ], JSON_THROW_ON_ERROR));

        self::assertSame([202, 201], [$waiting->status, $opened->status]);
    }

    public function testBringsNothingWithoutALineOfTheProject(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $root = self::root(NewProject::empty(), TestDatabase::empty('sqlite:'));

        self::assertSame(404, self::post($root, '/v1/key-sessions', '{}')->status);
    }

    public function testAsksForTheTableOfThePackage(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $folder = self::projectWithTheLines();
        self::addTablesOfTheSessions($folder);

        $this->expectExceptionObject(new LogicException(new KeyTable()->advice()));

        self::root($folder, TestDatabase::empty('sqlite:'))->commands->migrate()->run([], static function (): void {});
    }

    public function testRefusesTwoFilesOfTheSamePackage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('/a/Keyrings.php and /b/Keyrings.php hold the lines of the same package.');

        Packages::of([KeyringPackage::class], ['/a/Keyrings.php', '/b/Keyrings.php']);
    }

    public function testReadsOnlyTheFileOfThePackage(): void
    {
        $packages = Packages::of([KeyringPackage::class], ['/a/OtherKeyrings.php']);

        self::assertSame([], $packages->routes());
    }

    public function testNamesTheFileWithoutALine(): void
    {
        $root = NewProject::with(self::FILE, '<?php');

        $this->expectExceptionObject(new LogicException("{$root}/" . self::FILE . ' opens no door.'));

        Packages::of([KeyringPackage::class], ["{$root}/" . self::FILE]);
    }

    public function testRefusesAnObjectThatIsAlreadyThere(): void
    {
        $file = self::projectWithTheLines() . '/' . self::FILE;
        $package = Packages::of([KeyringPackage::class], [$file]);
        $database = TestDatabase::withCrates('sqlite:');
        $sessions = SessionCounter::on($database)->sessions;
        $core = new Services($database->transaction, static fn(): Sessions => $sessions);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(SignInWithKey::class . ', which is already there (K8).');

        $package->addTo([SignInWithKey::class => new stdClass()], $core);
    }

    private static function rootWithTheTables(TestDatabase $database, string $lines = 'Keyrings.php'): CompositionRoot
    {
        $folder = self::projectWithTheLines($lines);
        self::addTablesOfTheSessions($folder);
        $migration = (string) file_get_contents(new KeyTable()->file());
        file_put_contents(
            "{$folder}/migrations/20261231_000005_create_door_keys.sql",
            "{$migration}INSERT INTO door_keys (code, user_id) VALUES ('k1', 'ada');",
        );
        $root = self::root($folder, $database);
        $root->commands->migrate()->run([], static function (): void {});

        return $root;
    }

    private static function addTablesOfTheSessions(string $folder): void
    {
        $tables = [
            TableModel::UserSessions,
            TableModel::SessionRevocations,
            TableModel::SessionStore,
            TableModel::PendingSignIns,
            TableModel::MfaEnrollments,
        ];

        foreach ($tables as $position => $table) {
            copy($table->file(), "{$folder}/migrations/20261231_00000{$position}_{$table->value}");
        }
    }

    private static function projectWithTheLines(string $lines = 'Keyrings.php'): string
    {
        return NewProject::with(self::FILE, (string) file_get_contents(__DIR__ . "/Keyring/{$lines}"));
    }

    private static function root(string $folder, TestDatabase $database): CompositionRoot
    {
        $settings = new CoreSettings(['DATABASE_URL' => $database->address, 'TRUSTED_PROXIES' => 'none']);

        return new CompositionRoot($settings, new ProjectFolder($folder));
    }

    private static function post(CompositionRoot $root, string $address, string $body): OutgoingResponse
    {
        $request = new Request('POST', $address, ['content-type' => 'application/json'], IncomingBody::of($body));

        return $root->app(Steps::ofAStart())->handle($request, Steps::ofARequest());
    }
}
