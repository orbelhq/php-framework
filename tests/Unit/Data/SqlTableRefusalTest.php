<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Domain\RefusedException;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\RefusingSqlite;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A write that the server refuses answers by the SQLSTATE of its error.
 */
final class SqlTableRefusalTest extends TestCase
{
    #[TestWith(['22001'])]
    #[TestWith(['22003'])]
    #[TestWith(['22007'])]
    #[TestWith(['22008'])]
    #[TestWith(['22021'])]
    #[TestWith(['22P02'])]
    #[TestWith(['22P05'])]
    public function testAValueThatItsColumnCannotHoldIsUnprocessable(string $sqlState): void
    {
        $this->expectExceptionObject(new HttpException(422, SqlTable::UNFIT_VALUE));

        self::table($sqlState)->insert(['name' => 'php']);
    }

    #[TestWith(['23505'])]
    #[TestWith(['23000'])]
    public function testAConstraintOfTheTableIsAConflict(string $sqlState): void
    {
        $this->expectExceptionObject(new RefusedException(SqlTable::CONFLICT));

        self::table($sqlState)->insert(['name' => 'php']);
    }

    public function testAnotherErrorOfTheServerReachesTheCaller(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('SQLSTATE[22012]');

        self::table('22012')->insert(['name' => 'php']);
    }

    private static function table(string $sqlState): SqlTable
    {
        $db = new Database(new RefusingSqlite($sqlState));
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');

        return new SqlTable($db, 'tags');
    }
}
