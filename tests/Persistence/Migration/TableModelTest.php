<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Migration;

use Orbel\Persistence\Migration\TableModel;
use PHPUnit\Framework\TestCase;

final class TableModelTest extends TestCase
{
    private const string STUBS = __DIR__ . '/../../../src/Persistence/Migration/stubs';

    public function testKeepsTheTablesOfEveryProjectInTheirOwnFolder(): void
    {
        $files = array_values(array_diff(scandir(self::STUBS . '/every-project'), ['.', '..']));

        self::assertEqualsCanonicalizing(array_column(TableModel::OF_EVERY_PROJECT, 'value'), $files);
    }

    public function testHasAStubForEachTable(): void
    {
        foreach (TableModel::cases() as $table) {
            self::assertFileExists($table->file());
        }
    }
}
