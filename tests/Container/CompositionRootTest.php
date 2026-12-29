<?php

declare(strict_types=1);

namespace Orbel\Tests\Container;

use InvalidArgumentException;
use LogicException;
use Orbel\Config\Settings;
use Orbel\Container\CompositionRoot;
use Orbel\Container\Project;
use Orbel\Http\Outcome;
use Orbel\Http\Request;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CompositionRootTest extends TestCase
{
    private const string COUNT = '{"first":0,"second":0}';

    #[TestWith(['/v1/parcel-counts'], 'a read')]
    #[TestWith(['/v1/repeatable-parcel-counts'], 'a read of one moment')]
    public function testBuildsWhatTheRoutesOfAProjectNeed(string $address): void
    {
        $root = self::migrated(TestDatabase::empty('sqlite:')->address);

        self::assertSame(self::COUNT, self::call($root, "{$address}?sender=Ada")->response->content);
    }

    public function testStopsOnlyTheRoutesOfACopyThatDoesNotAnswer(): void
    {
        $main = 'postgresql://ann:secret@127.0.0.1:1/shop';
        $root = self::root(['DATABASE_URL' => $main, 'DATABASE_READ_URL' => "{$main}_copy"]);

        $outcome = self::call($root, '/v1/parcels/01a2bf1d-e9d1-7391-8617-055f7d613e48/copies');

        self::assertSame([503, 'busy'], [$outcome->response->status, $outcome->errorCode]);
    }

    public function testRefusesACopyOfAnotherType(): void
    {
        $root = self::root([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'DATABASE_READ_URL' => 'mysql://ann:secret@127.0.0.1/shop',
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DATABASE_READ_URL is mysql and DATABASE_URL is sqlite.');

        $root->app();
    }

    /** @param string $sentence what the developer reads */
    #[TestWith(['circle', 'These classes need each other'], 'a circle')]
    #[TestWith(['double', 'Keep one (I4)'], 'two classes for an interface')]
    #[TestWith(['hidden', 'would keep $total from one request to the next.'], 'a parent that remembers')]
    #[TestWith(['missing', 'implements Missing'], 'no class for an interface')]
    public function testRefusesAProjectThatItCannotBuild(string $fault, string $sentence): void
    {
        $address = TestDatabase::empty('sqlite:')->address;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        self::root(['DATABASE_URL' => $address], "/faults/{$fault}")->app();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWarnsAboutAnAccountThatCanDeleteATable(string $server): void
    {
        $reader = Reader::ofTheLogs();
        $base = TestDatabase::withCrates($server);

        self::root(['DATABASE_URL' => $base->address])->databaseCheck()->warnAboutRights();

        $isServer = $base->connection->engine->name() !== 'sqlite';
        self::assertSame($isServer, str_contains($reader->text(), '"database.too_many_rights"'));
    }

    public function testRefusesADatabaseWithoutItsTables(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Start the word migrate first');

        self::root(['DATABASE_URL' => TestDatabase::empty('sqlite:')->address])->databaseCheck()->refuseMissingTable();
    }

    public function testReadsTheFileOfTheProjectFromAnyFolder(): void
    {
        $root = self::root(['DATABASE_URL' => 'sqlite://nowhere/app.db']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('/tests/Witness/nowhere/app.db" does not exist.');

        $root->migrations()->run(static function (): void {});
    }

    public function testNamesAWrongAddressForTheWordMigrate(): void
    {
        $root = self::root(['DATABASE_URL' => 'sqlite:app.db', 'MIGRATE_DATABASE_URL' => 'nowhere']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('MIGRATE_DATABASE_URL');

        $root->migrations();
    }

    private static function call(CompositionRoot $root, string $address): Outcome
    {
        return $root->app()->handle(new Request('GET', $address, [], static fn(): string => ''));
    }

    private static function migrated(string $address): CompositionRoot
    {
        $root = self::root(['DATABASE_URL' => $address]);
        $root->migrations()->run(static function (): void {});
        $root->databaseCheck()->refuseMissingTable();
        $root->databaseCheck()->refuseUnsafeServer();

        return $root;
    }

    /** @param array<string, string> $settings */
    private static function root(array $settings, string $folder = ''): CompositionRoot
    {
        return new CompositionRoot(
            new Settings($settings),
            new Project((string) realpath(__DIR__ . "/../Witness{$folder}")),
        );
    }
}
