<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\ProjectSummary;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Route;
use Orbel\Testing\EmptyDatabase;
use Orbel\Testing\TestSettings;
use Orbel\Tests\Composition\Package\Keyring\CountKeys;
use Orbel\Tests\Composition\Package\Keyring\LentKeys;
use Orbel\Tests\Composition\Package\Keyring\LoseKey;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\NewProject;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Composer remembers what it found, so each test has its own process. */
#[RunTestsInSeparateProcesses]
final class PackageTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    public function testAddsATableAnAddressAndAWayToSignIn(): void
    {
        $opened = self::project()->signIn();

        self::assertSame(201, $opened->status);
        self::assertStringContainsString('"token":', $opened->content);
    }

    public function testNamesTheWayToSignInAsTheActionOfThePackage(): void
    {
        $project = self::project();

        $project->signIn();

        $sql = 'SELECT method AS found FROM user_sessions';
        self::assertSame(['key'], KeyringProject::texts($project->database, $sql));
    }

    public function testAsksASecondProofBeforeTheSession(): void
    {
        $folder = KeyringProject::folder('KeyringsWithMfa.php');
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder);

        $waiting = $project->signIn();
        preg_match('/"mfaToken":"([^"]+)"/', $waiting->content, $found);
        $token = $found[1] ?? '';
        $opened = $project->post('/v1/mfa-sessions', "{\"mfaToken\": \"{$token}\", \"code\": \"123456\"}");

        self::assertSame([202, 201], [$waiting->status, $opened->status]);
    }

    public function testShowsAValueThatOnlyThePackageKnows(): void
    {
        self::assertSame('{"count":1}', self::project()->get('/v1/key-count')->content);
    }

    public function testBringsNothingWithoutALineOfTheProject(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $settings = new CoreSettings(KeyringProject::settings('sqlite::memory:'));
        $app = new CompositionRoot($settings, new ProjectFolder(NewProject::empty()))->app(Steps::ofAStart());
        $request = new Request('POST', '/v1/key-sessions', [], IncomingBody::of('{}'));

        self::assertSame(404, $app->handle($request, Steps::ofARequest())->status);
    }

    public function testAsksForTheTableOfThePackage(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $settings = new CoreSettings(KeyringProject::settings('sqlite::memory:'));
        $root = new CompositionRoot($settings, new ProjectFolder(KeyringProject::folder()));

        $this->expectExceptionObject(new LogicException(
            'This project needs the table of create_door_keys.sql, which is not in migrations/. '
            . 'Run: orbel add keyring (K18)',
        ));

        $root->commands->migrate($settings)->run([], static function (): void {});
    }

    public function testDoesTheWorkThatThePackageAsksForLater(): void
    {
        $project = self::project();

        $project->runLoseKey();
        $share = new PlaceShare(Workshop::folder(), 2);
        $project->root->workerSharing($share)->workOnce(Workshop::heartbeat());

        self::assertSame([], $project->keys('code'));
    }

    public function testRevokesWhatThePackageGaveWithTheSessions(): void
    {
        $project = self::project();

        $project->runLoseKey();

        $revoked = 'SELECT code AS found FROM door_keys WHERE is_revoked = TRUE';
        self::assertSame(['k1'], KeyringProject::texts($project->database, $revoked));
    }

    public function testAsksARecentSignInForAnActionOfThePackage(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $folder = KeyringProject::folder();
        copy(__DIR__ . '/Keyring/DoorRoutes.php', "{$folder}/src/Shop/EntryPoints/DoorRoutes.php");
        $settings = new CoreSettings(KeyringProject::settings('sqlite::memory:'));

        $routes = new ProjectNeeds($settings, new ProjectFolder($folder))->routes;

        $lost = array_find($routes, static fn(Route $route): bool => $route->action === LoseKey::class);
        self::assertTrue($lost?->asksRecentLogin);
    }

    public function testShowsTheRoutesOfThePackageToTheCommandOrbel(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');

        $summary = ProjectSummary::written(new ProjectFolder(KeyringProject::folder()));

        self::assertStringContainsString('{"domain":null,"method":"POST","path":"/v1/key-sessions"', $summary);
    }

    public function testGivesToATestTheSettingsThatThePackageNeeds(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $database = new EmptyDatabase('', []);

        self::assertSame(['silver', 'black'], [
            new TestSettings([], $database)->core->ofTheProject->text('KEYRING_COLOR'),
            new TestSettings(['KEYRING_COLOR' => 'black'], $database)->core->ofTheProject->text('KEYRING_COLOR'),
        ]);
    }

    public function testLetsAProjectReceiveWhatThePackageOffers(): void
    {
        self::assertSame(204, self::startWithAClassThatReceives(LentKeys::class)->status);
    }

    public function testKeepsTheOtherObjectsOfThePackageForTheCore(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('LockDoor asks for ' . CountKeys::class . ', that the core keeps');

        self::startWithAClassThatReceives(CountKeys::class);
    }

    public function testServesTheRoutesThatNameItsActionsWithoutAnyLine(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $file = 'src/Shop/EntryPoints/DoorRoutes.php';
        $folder = NewProject::with($file, (string) file_get_contents(__DIR__ . '/Keyring/DoorRoutes.php'));
        $settings = new CoreSettings(KeyringProject::settings('sqlite::memory:'));

        $needs = new ProjectNeeds($settings, new ProjectFolder($folder));

        self::assertSame([LoseKey::class], $needs->packages->teamActions());
    }

    /** @param array<string, string> $settings */
    #[TestWith([[], 'gold'], 'the usual one')]
    #[TestWith([['KEYRING_COLOR' => ''], 'gold'], 'an empty one')]
    #[TestWith([['KEYRING_COLOR' => 'red'], 'red'], 'the one of the project')]
    public function testRenewsItsLinesEachTimeThatTheTablesAreUpdated(array $settings, string $color): void
    {
        self::assertSame([$color], self::project($settings)->keys('color'));
    }

    #[TestWith(['Bearer eyJh.ada==', 204, ''])]
    #[TestWith(['Bearer eyJh.tom==', 401, 'token_expired'])]
    public function testAcceptsTheAccountsOfAnotherService(string $authorization, int $status, string $reason): void
    {
        InstalledPackage::in('orbel/directory', __DIR__ . '/Directory');
        $folder = NewProject::with('src/Shop/EntryPoints/Directory.php', '<?php');
        file_put_contents("{$folder}/src/Shop/EntryPoints/ShelfRoutes.php", <<<'PHP'
            <?php
            final class LookAtShelves
            {
                public function run(Orbel\Application\Caller $caller): void {}
            }
            Orbel\Routing\Route::get('/v1/shelves', LookAtShelves::class);
            PHP);
        $database = TestDatabase::empty('sqlite:');
        $settings = new CoreSettings(KeyringProject::settings($database->address));
        $app = new CompositionRoot($settings, new ProjectFolder($folder))->app(Steps::ofAStart());
        $request = new Request('GET', '/v1/shelves', ['authorization' => $authorization], IncomingBody::of(''));

        $answer = $app->handle($request, Steps::ofARequest());
        self::assertSame([$status, $reason], [$answer->status, $answer->reason]);
    }

    public function testCorrectsTheNameOfASettingOfThePackage(): void
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $logs = Reader::ofTheLogs();
        $settings = new CoreSettings([...KeyringProject::settings('sqlite::memory:'), 'KEYRING_COLOUR' => 'red']);

        $command = CompositionRoot::commands($settings, new ProjectFolder(NewProject::empty()))['migrate'] ?? null;
        $command === null ? self::fail('Nothing prepares the database.') : $command();

        self::assertSame(['KEYRING_COLOUR'], array_column($logs->lines(), 'setting.given'));
    }

    /** @param class-string $received */
    private static function startWithAClassThatReceives(string $received): OutgoingResponse
    {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $folder = KeyringProject::folder();
        file_put_contents("{$folder}/src/Shop/EntryPoints/LockRoutes.php", <<<PHP
            <?php
            final readonly class LockDoor
            {
                public function __construct(private {$received} \$keys) {}

                public function run(Orbel\Application\Caller \$caller): void {}
            }
            Orbel\Routing\Route::post('/v1/locks', LockDoor::class, 204)->public();
            PHP);
        $project = new KeyringProject(TestDatabase::empty('sqlite:'), $folder);

        return $project->post('/v1/locks', '{}');
    }

    /** @param array<string, string> $settings */
    private static function project(array $settings = []): KeyringProject
    {
        return new KeyringProject(TestDatabase::empty('sqlite:'), KeyringProject::folder(), $settings);
    }
}
