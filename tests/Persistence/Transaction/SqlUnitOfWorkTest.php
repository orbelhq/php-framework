<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Transaction;

use LogicException;
use Orbel\Application\UnitOfWork;
use Orbel\Persistence\Transaction\SqlUnitOfWork;
use Orbel\Tests\Persistence\Crates;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class SqlUnitOfWorkTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresWhatItsWorkSaves(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $unit = self::unit($base);

        self::assertSame('stored', $unit->run(static function () use ($base): string {
            $base->database->save('crates', Crates::new('Books'), searchable: ['label']);

            return 'stored';
        }));
        self::assertCount(1, $base->reads()->rows('SELECT id FROM crates'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAnotherOneInsideAndStoresNothing(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $unit = self::unit($base);

        try {
            $unit->run(static function () use ($base, $unit): void {
                $base->database->save('crates', Crates::new('Books'), searchable: ['label']);
                $unit->run(static fn(): null => null);
            });
            self::fail('The second one was accepted.');
        } catch (LogicException $refusal) {
            self::assertStringContainsString('T15', $refusal->getMessage());
        }

        self::assertSame([], $base->reads()->rows('SELECT id FROM crates'));
    }

    private static function unit(TestDatabase $base): UnitOfWork
    {
        return new SqlUnitOfWork($base->transaction);
    }
}
