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
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Persistence\Warehouse\Weight;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CompositionRootTest extends TestCase
{
    private const string LOCKS = '20261229_000000_create_transaction_locks.sql';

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

        self::assertSame([503, 'busy'], [$outcome->response->status, $outcome->errorCode]);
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

    public function testRefusesACopyOfAnotherType(): void
    {
        $root = self::root([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'DATABASE_REPLICA_URL' => 'mysql://ann:secret@127.0.0.1/shop',
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DATABASE_REPLICA_URL is mysql and DATABASE_URL is sqlite.');

        $root->app();
    }

    /** @param string $sentence what the developer reads */
    #[TestWith(['circle', 'These classes need each other'], 'a circle')]
    #[TestWith(['double', 'Keep one (I4)'], 'two classes for an interface')]
    #[TestWith(['feature-answer', 'returns the same'], 'two answers for one address')]
    #[TestWith(['feature-input', 'receives and returns the same'], 'two inputs for one address')]
    #[TestWith(['hidden', 'would keep $total from one request to the next.'], 'a parent that remembers')]
    #[TestWith(['missing', 'implements Missing'], 'no class for an interface')]
    #[TestWith(['static-variable', 'run() would keep $total from one request to the next.'], 'a static variable')]
    public function testRefusesAProjectThatItCannotBuild(string $fault, string $sentence): void
    {
        $address = TestDatabase::empty('sqlite:')->address;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        self::root(['DATABASE_URL' => $address], "/faults/{$fault}")->app();
    }

    public function testReadsTheFileOfTheProjectFromAnyFolder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/tests/Witness/nowhere/app.db" does not exist.');

        self::start('migrate', ['DATABASE_URL' => 'sqlite://nowhere/app.db']);
    }

    /** Without this, the database that does not answer hides a wrong port. */
    #[TestWith(['DATABASE_REPLICA_URL', 'nowhere'], 'the address of the copy')]
    #[TestWith(['TRUSTED_PROXIES', 'nowhere'], 'the proxies')]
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
        $project = self::newProject();
        mkdir("{$project}/src/Shop/Domain", recursive: true);
        $code = 'namespace Trial; interface Scales { public function weigh(): \\' . Weight::class . '; }';
        file_put_contents("{$project}/src/Shop/Domain/Scales.php", "<?php {$code}");
        require "{$project}/src/Shop/Domain/Scales.php";

        new CompositionRoot(new Settings(self::onSqlite()), new ProjectFolder($project))->app();

        self::assertSame(['kilograms'], array_keys(ValueFields::of(new Weight(new Number(3)))));
    }

    public function testServesThePublicFolderOfTheProject(): void
    {
        $project = self::newProject();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$project}/public/index.php does not exist.");

        self::start('serve', self::onSqlite(), $project);
    }

    public function testDoesNotServeAFeatureWithoutItsTable(): void
    {
        $project = self::newProject();
        mkdir("{$project}/src/Previews/EntryPoints", recursive: true);
        $routes = 'src/Previews/EntryPoints/PreviewRoutes.php';
        copy(self::WITNESS . "/{$routes}", "{$project}/{$routes}");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel add feature-flags ');

        self::start('serve', self::onSqlite(), $project);
    }

    public function testDoesNotKeepIdempotencyKeysWithoutTheirTable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel add idempotency ');

        self::start('serve', [...self::onSqlite(), 'IDEMPOTENCY_STORE' => 'database'], self::newProject());
    }

    public function testDoesNotServeWithoutTheTableThatEveryProjectUses(): void
    {
        $project = self::newProject();
        unlink("{$project}/migrations/" . self::LOCKS);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel update ');

        self::start('serve', self::onSqlite(), $project);
    }

    /** @return array<string, string> */
    private static function onSqlite(): array
    {
        return ['DATABASE_URL' => TestDatabase::empty('sqlite:')->address, 'TRUSTED_PROXIES' => 'none'];
    }

    private static function newProject(): string
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src", recursive: true);
        mkdir("{$root}/migrations");
        copy(__DIR__ . '/../migrations/create_transaction_locks.sql', "{$root}/migrations/" . self::LOCKS);

        return $root;
    }

    #[TestWith(['', 400, 'idempotency_not_enabled'], 'not enabled')]
    #[TestWith(['database', 422, 'idempotency_key_too_short'], 'enabled')]
    public function testReadsAKeyOnlyWhenTheProjectKeepsThem(string $store, int $status, string $errorCode): void
    {
        $address = TestDatabase::empty('sqlite:')->address;
        $root = self::root(['DATABASE_URL' => $address, 'IDEMPOTENCY_STORE' => $store]);
        $body = '{"trackingNumber":"AB12345678","sender":"Ada","label":"Books"}';
        $headers = ['content-type' => 'application/json', 'idempotency-key' => 'short'];

        $outcome = $root->app()->handle(new Request('POST', '/v1/parcels', $headers, static fn(): string => $body));

        self::assertSame([$status, $errorCode], [$outcome->response->status, $outcome->errorCode]);
    }

    public function testRefusesAKeyOnARouteOutsideOfATransaction(): void
    {
        $root = self::root(['DATABASE_URL' => TestDatabase::empty('sqlite:')->address]);
        $address = '/v1/parcels/01890a5d-ac96-774b-bcce-b302099a8057/units';
        $headers = ['content-type' => 'application/json', 'idempotency-key' => 'a-key-of-more-than-sixteen-characters'];
        $body = '{"units":"one"}';

        $outcome = $root->app()->handle(new Request('POST', $address, $headers, static fn(): string => $body));

        self::assertSame('idempotency_not_enabled', $outcome->errorCode);
    }

    private static function call(CompositionRoot $root, string $address, string $method = 'GET'): Outcome
    {
        return $root->app()->handle(new Request($method, $address, [], static fn(): string => ''));
    }

    /** @param array<string, string> $settings */
    private static function start(string $command, array $settings, string $folder = self::WITNESS): void
    {
        $commands = CompositionRoot::commands(new Settings($settings), new ProjectFolder($folder));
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
