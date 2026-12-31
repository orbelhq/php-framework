<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Statement;

use Orbel\Decimal\Decimal;
use Orbel\Decimal\InvalidDecimal;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StoredDecimalTest extends TestCase
{
    private const string LARGEST = '999999999999.999999';

    private const array SORTED = ['-' . self::LARGEST, '-0.000001', '0', '0.1', '0.2', '9', '10.5', self::LARGEST];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSortsAndFindsNumbersWithoutALoss(string $server): void
    {
        $base = self::withNumbers($server, array_reverse(self::SORTED));
        $sorted = $base->reads()->rows('SELECT value FROM numbers ORDER BY value');
        $sql = 'SELECT value FROM numbers WHERE value > ? AND value < ?';
        $found = $base->reads()->rows($sql, new Decimal('9'), new Decimal(self::LARGEST));

        self::assertSame(self::SORTED, array_map(self::text(...), $sorted));
        self::assertSame(['10.5'], array_map(self::text(...), $found));
    }

    #[TestDox('Refuses to store $value, which a database would change')]
    #[TestWith(['1000000000000'])]
    #[TestWith(['-1000000000000'])]
    #[TestWith(['0.0000001'])]
    public function testRefusesANumberThatADatabaseWouldChange(string $value): void
    {
        $this->expectExceptionObject(
            new InvalidDecimal('A stored number has at most 12 digits before the point and 6 after.'),
        );

        Statement::of('SELECT ?', [new Decimal($value)]);
    }

    /** @param list<string> $values */
    private static function withNumbers(string $server, array $values): TestDatabase
    {
        $base = TestDatabase::empty($server);
        $base->prepare('CREATE TABLE numbers (value BIGINT NOT NULL)');

        $sql = 'INSERT INTO numbers (value) VALUES (?)';

        foreach ($values as $value) {
            $add = static fn() => $base->transaction->execute($sql, new Decimal($value));
            $base->transaction->run($add);
        }

        return $base;
    }

    private static function text(Row $row): string
    {
        return $row->decimal('value')->value;
    }
}
