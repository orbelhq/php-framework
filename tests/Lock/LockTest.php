<?php

declare(strict_types=1);

namespace Orbel\Tests\Lock;

use InvalidArgumentException;
use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Lock\Lock;
use Orbel\Lock\LockTaken;
use Orbel\Lock\OpenTransactions;
use Orbel\Lock\SqlLocks;
use Orbel\Observability\Metrics\Steps;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\NewProject;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LockTest extends TestCase
{
    public function testGivesTheResultOfTheWork(): void
    {
        self::start('sqlite:');

        self::assertSame('done', Lock::alone('import', '30 seconds', static fn(): string => 'done'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAWorkThatAnotherOneDoes(string $server): void
    {
        $base = self::start($server);

        $this->expectException(LockTaken::class);
        $this->expectExceptionMessage('Another program does "import" now.');

        Lock::alone('import', '30 seconds', static function () use ($base): void {
            self::locks($base->again())->take('import', 'another one', 30);
        });
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLetsAnotherWorkGoOn(string $server): void
    {
        self::start($server);
        $inner = static fn(): string => Lock::alone('export', '30 seconds', static fn(): string => 'both');

        self::assertSame('both', Lock::alone('import', '30 seconds', $inner));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testIsFreeAfterAWorkThatFailed(string $server): void
    {
        self::start($server);

        try {
            Lock::alone('import', '30 seconds', static fn() => throw new RuntimeException('The work fails.'));
        } catch (RuntimeException $error) {
            self::assertSame('The work fails.', $error->getMessage());
        }

        self::assertSame('done', Lock::alone('import', '30 seconds', static fn(): string => 'done'));
    }

    public function testKeepsTheResultWhenTheLockCannotBeReleased(): void
    {
        $base = self::start('sqlite:');
        $logs = Reader::ofTheLogs();

        $result = Lock::alone('import', '30 seconds', static function () use ($base): string {
            $base->prepare('DROP TABLE locks');

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    #[TestWith(['', '30 seconds', '1 to 100 characters'], 'no name')]
    #[TestWith([101, '30 seconds', '1 to 100 characters'], 'a long name')]
    #[TestWith(["\xff", '30 seconds', 'in UTF-8'], 'a name that is not in UTF-8')]
    #[TestWith(['import', '30', "Write '30 seconds'"], 'no duration')]
    public function testRefusesAWrongUse(string|int $name, string $duration, string $sentence): void
    {
        self::start('sqlite:');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($sentence);

        Lock::alone(is_int($name) ? str_repeat('é', $name) : $name, $duration, static function (): void {});
    }

    public function testAcceptsTheLongestName(): void
    {
        self::start('sqlite:');

        self::assertTrue(Lock::alone(str_repeat('é', 100), '1 second', static fn(): bool => true));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testIsNotTakenDuringATransaction(string $server): void
    {
        $base = self::start($server);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('->outsideTransaction()');

        $base->transaction->run(
            static fn(): bool => Lock::alone('import', '30 seconds', static fn(): bool => true),
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testIsNotTakenDuringARepeatableRead(string $server): void
    {
        $base = self::start($server);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('->repeatableRead()');

        $base->readSide->repeatableRead(
            static fn(): bool => Lock::alone('import', '30 seconds', static fn(): bool => true),
        );
    }

    #[TestWith(['30 seconds', 30])]
    #[TestWith(['2 hours', 7_200])]
    public function testKeepsTheLockForTheDurationOfTheProject(string $duration, int $seconds): void
    {
        $base = self::start('sqlite:');
        $before = time();

        $end = Lock::alone('import', $duration, static fn(): int => self::row($base)->time('ends_at')->getTimestamp());

        self::assertEqualsWithDelta($before + $seconds, $end, 2);
    }

    public function testGivesEachWorkItsOwnOwner(): void
    {
        $base = self::start('sqlite:');
        $owner = static fn(): string => self::row($base)->text('owner');

        self::assertNotSame(
            Lock::alone('import', '30 seconds', $owner),
            Lock::alone('import', '30 seconds', $owner),
        );
    }

    public function testUsesTheDatabaseOfTheProject(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $settings = new CoreSettings(['DATABASE_URL' => $base->address, 'TRUSTED_PROXIES' => 'none']);
        new CompositionRoot($settings, new ProjectFolder(NewProject::empty()))->app(Steps::ofAStart());

        $owner = Lock::alone('import', '30 seconds', static fn(): string => self::row($base)->text('owner'));

        self::assertNotSame('', $owner);
    }

    private static function row(TestDatabase $base): Row
    {
        return $base->readSide->rows(Statement::of('SELECT owner, ends_at FROM locks', []))[0]
            ?? self::fail('No lock is taken.');
    }

    private static function locks(TestDatabase $base): SqlLocks
    {
        return new SqlLocks($base->transaction);
    }

    private static function start(string $server): TestDatabase
    {
        $base = TestDatabase::withCrates($server);
        Lock::start(self::locks($base), new OpenTransactions($base->transaction, $base->readSide));

        return $base;
    }
}
