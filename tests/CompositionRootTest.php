<?php

declare(strict_types=1);

namespace Orbel\Tests;

use InvalidArgumentException;
use LogicException;
use Orbel\CompositionRoot;
use Orbel\Config\Settings;
use Orbel\Discovery\ProjectFolder;
use Orbel\Domain\ValueFields;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Outcome;
use Orbel\Number\Number;
use Orbel\Observability\Steps;
use Orbel\Security\Crypt;
use Orbel\Security\PrivateFolder;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Persistence\Warehouse\Weight;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CompositionRootTest extends TestCase
{
    private const string WITNESS = __DIR__ . '/Witness';

    private const string COUNT = '{"first":0,"second":0}';

    #[TestWith(['/v1/parcel-counts'], 'a read')]
    #[TestWith(['/v1/repeatable-parcel-counts'], 'a read of one moment')]
    public function testBuildsWhatTheRoutesOfAProjectNeed(string $address): void
    {
        $root = self::migrated(TestDatabase::empty('sqlite:')->address);

        self::assertSame(self::COUNT, self::call($root, "{$address}?sender=Ada")->response->content);
    }

    #[TestWith(['/v1/parcels/01a2bf1d-e9d1-7391-8617-055f7d613e48'], 'the main database')]
    #[TestWith(['/v1/parcels/01a2bf1d-e9d1-7391-8617-055f7d613e48/copies'], 'the copy')]
    public function testAsksToWaitForADatabaseThatDoesNotAnswer(string $address): void
    {
        $main = 'postgresql://ann:secret@127.0.0.1:1/shop';
        $root = self::root(['DATABASE_URL' => $main, 'DATABASE_REPLICA_URL' => "{$main}_copy"]);

        $reader = Reader::ofTheLogs();

        $outcome = self::call($root, $address);

        self::assertSame([503, 'busy'], [$outcome->response->status, $outcome->response->errorCode]);
        self::assertSame(['exception'], array_column($reader->lines(), 'event.name'));
    }

    public function testWritesWhatALibraryLogs(): void
    {
        $root = self::migrated(TestDatabase::empty('sqlite:')->address);
        $logs = Reader::ofTheLogs();

        self::call($root, '/v1/library-messages', 'POST');

        self::assertContains('library.message', array_column($logs->lines(), 'event.name'));
    }

    public function testDoesNotNameACopyThatTheProjectDoesNotHave(): void
    {
        $root = self::root(['DATABASE_URL' => 'postgresql://ann:secret@127.0.0.1:1/shop']);
        $reader = Reader::ofTheLogs();

        self::call($root, '/v1/parcels/01a2bf1d-e9d1-7391-8617-055f7d613e48/copies');

        self::assertStringNotContainsString('DATABASE_REPLICA_URL', serialize($reader->lines()));
    }

    public function testReadsTheFileOfTheProjectFromAnyFolder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/tests/Witness/nowhere/app.db" does not exist.');

        self::start('migrate', ['DATABASE_URL' => 'sqlite://nowhere/app.db']);
    }

    /** Without this, the database that does not answer hides a wrong port. */
    #[TestWith(['DATABASE_REPLICA_URL', 'nowhere'], 'the address of the copy')]
    #[TestWith(['DATABASE_REPLICA_URL', 'mysql://ann:secret@127.0.0.1/shop'], 'a copy of another type')]
    #[TestWith(['TRUSTED_PROXIES', 'nowhere'], 'the proxies')]
    #[TestWith(['ALLOWED_ORIGINS', '*'], 'the websites')]
    #[TestWith(['PORT', 'web'], 'the port')]
    #[TestWith(['DATABASE_CONNECTIONS', '5000'], 'the number of connections')]
    public function testDoesNotServeWithAWrongSetting(string $name, string $value): void
    {
        $settings = ['DATABASE_URL' => TestDatabase::unreachable()->address, 'TRUSTED_PROXIES' => 'none'];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($name);

        self::start('serve', [...$settings, $name => $value]);
    }

    #[RunInSeparateProcess]
    public function testKnowsAValueThatAProjectOnlyNames(): void
    {
        $code = 'namespace Trial; interface Scales { public function weigh(): \\' . Weight::class . '; }';
        $project = NewProject::with('src/Shop/Domain/Scales.php', "<?php {$code}");
        require "{$project}/src/Shop/Domain/Scales.php";

        new CompositionRoot(new Settings(self::onSqlite()), new ProjectFolder($project))->app(Steps::ofAStart());

        self::assertSame(['kilograms'], array_keys(ValueFields::of(new Weight(new Number(3)))));
    }

    public function testAsksForAKeyWhenTheProjectEncrypts(): void
    {
        $project = NewProject::with('src/Shop/Application/notes.php', '<?php use Orbel\Security\Crypt;');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ENCRYPTION_KEY is missing');

        new CompositionRoot(new Settings(self::onSqlite()), new ProjectFolder($project))->app(Steps::ofAStart());
    }

    public function testEncryptsWithTheKeyOfTheProject(): void
    {
        $settings = [...self::onSqlite(), 'ENCRYPTION_KEY' => base64_encode(str_repeat('a', 32))];

        self::root($settings)->app(Steps::ofAStart());

        self::assertSame('a secret', Crypt::decrypt(Crypt::encrypt('a secret')));
    }

    /** PHP keeps the temporary folder that it reads first. */
    #[RunInSeparateProcess]
    public function testRefusesToStartWhenOthersCanOpenTheFolderOfThePasswords(): void
    {
        $temporary = '/var/tmp/orbel-' . bin2hex(random_bytes(8));
        mkdir($temporary);
        putenv("TMPDIR={$temporary}");
        self::assertSame($temporary, sys_get_temp_dir());
        $project = NewProject::with('src/Shop/Application/notes.php', '<?php use Orbel\Security\Password;');
        chmod(PrivateFolder::in($temporary), 0o755);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is not a private folder');

        new CompositionRoot(new Settings(self::onSqlite()), new ProjectFolder($project))->app(Steps::ofAStart());
    }

    public function testServesThePublicFolderOfTheProject(): void
    {
        $project = NewProject::empty();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$project}/public/index.php does not exist.");

        self::start('serve', self::onSqlite(), $project);
    }

    public function testDoesNotServeAFeatureWithoutItsTable(): void
    {
        $routes = 'src/Previews/EntryPoints/PreviewRoutes.php';
        $project = NewProject::with($routes, (string) file_get_contents(self::WITNESS . "/{$routes}"));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel add feature-flags ');

        self::start('serve', self::onSqlite(), $project);
    }

    public function testDoesNotKeepIdempotencyKeysWithoutTheirTable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel add idempotency ');

        self::start('serve', [...self::onSqlite(), 'IDEMPOTENCY_STORE' => 'database'], NewProject::empty());
    }

    public function testDoesNotServeWithoutTheTableThatEveryProjectUses(): void
    {
        $project = NewProject::empty();
        unlink("{$project}/migrations/" . NewProject::LOCKS);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel update ');

        self::start('serve', self::onSqlite(), $project);
    }

    /** @return array<string, string> */
    private static function onSqlite(): array
    {
        return ['DATABASE_URL' => TestDatabase::empty('sqlite:')->address, 'TRUSTED_PROXIES' => 'none'];
    }

    #[TestWith(['', 400, 'idempotency_not_enabled'], 'not enabled')]
    #[TestWith(['database', 422, 'idempotency_key_too_short'], 'enabled')]
    public function testReadsAKeyOnlyWhenTheProjectKeepsThem(string $store, int $status, string $errorCode): void
    {
        $address = TestDatabase::empty('sqlite:')->address;
        $root = self::root(['DATABASE_URL' => $address, 'IDEMPOTENCY_STORE' => $store]);
        $body = '{"trackingNumber":"AB12345678","sender":"Ada","label":"Books"}';
        $headers = ['content-type' => 'application/json', 'idempotency-key' => 'short'];

        $request = new Request('POST', '/v1/parcels', $headers, static fn(): string => $body);
        $outcome = $root->app(Steps::ofAStart())->handle($request, Steps::ofARequest());

        self::assertSame([$status, $errorCode], [$outcome->response->status, $outcome->response->errorCode]);
    }

    public function testCountsTheRequestsOfTheProject(): void
    {
        apcu_clear_cache();
        $root = self::root([...self::onSqlite(), 'REQUESTS_PER_MINUTE' => '1']);
        self::call($root, '/v1/parcels');

        self::assertSame(429, self::call($root, '/v1/parcels')->response->status);
    }

    public function testStopsTheCallOfAnActionBeforeTheRequestOfItsRoute(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($silent);
        $service = (string) stream_socket_get_name($silent, false);
        $settings = new Settings([...self::onSqlite(), 'ALLOWED_PRIVATE_HOSTS' => $service]);
        $root = new CompositionRoot($settings, new ProjectFolder(NewProject::thatCalls($service)));
        Reader::ofTheLogs();
        $start = hrtime(true);

        $outcome = self::call($root, '/v1/silences', 'POST');

        self::assertSame(500, $outcome->response->status);
        self::assertEqualsWithDelta(1, (hrtime(true) - $start) / 1e9, 0.8);
    }

    private static function call(CompositionRoot $root, string $address, string $method = 'GET'): Outcome
    {
        $request = new Request($method, $address, [], static fn(): string => '');

        return $root->app(Steps::ofAStart())->handle($request, Steps::ofARequest());
    }

    /** @param array<string, string> $settings */
    private static function start(string $command, array $settings, string $folder = self::WITNESS): void
    {
        $given = new Settings(['TRUSTED_PROXIES' => 'none', ...$settings]);
        $commands = CompositionRoot::commands($given, new ProjectFolder($folder));
        ($commands[$command] ?? self::fail($command))()->run([], static function (): void {});
    }

    private static function migrated(string $address): CompositionRoot
    {
        self::start('migrate', ['DATABASE_URL' => $address]);

        return self::root(['DATABASE_URL' => $address]);
    }

    /** @param array<string, string> $settings */
    private static function root(array $settings, string $folder = ''): CompositionRoot
    {
        return new CompositionRoot(
            new Settings($settings),
            new ProjectFolder(self::WITNESS . $folder),
        );
    }
}
