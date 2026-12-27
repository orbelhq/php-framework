<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase
{
    #[TestWith(['Orbel\Doctrine\Entities'])]
    #[TestWith(['Orbel\Doctrine\Connection'])]
    #[TestWith(['Orbel\Database\Connection'])]
    #[TestWith(['pdo'])]
    #[TestWith(['PDOStatement'])]
    #[TestWith(['Pdo\Sqlite'])]
    #[TestWith(['mysqli_stmt'])]
    #[TestWith(['SQLite3Result'])]
    #[TestWith(['PgSql\Connection'])]
    #[TestWith(['MongoDB\Client'])]
    #[TestWith(['Doctrine\ORM\EntityManagerInterface'])]
    #[TestWith(['Doctrine\DBAL\Connection'])]
    #[TestWith(['Doctrine\DBAL\Types\TypeRegistry'])]
    #[TestWith(['Doctrine\Persistence\ObjectManager'])]
    #[TestWith(['Doctrine\ODM\MongoDB\DocumentManager'])]
    #[TestWith(['Illuminate\Database\Eloquent\Model'])]
    #[TestWith(['Cycle\ORM\Select'])]
    #[TestWith(['pg_query()'])]
    #[TestWith(['sqlsrv_connect()'])]
    public function testItGivesTheTables(string $name): void
    {
        self::assertTrue(Storage::has($name));
        self::assertTrue(Storage::gives($name));
    }

    #[TestWith(['Orbel\Data\Page'])]
    #[TestWith(['Orbel\Data\Seeder'])]
    #[TestWith(['Orbel\DoctrineLess\Entities'])]
    #[TestWith(['Orbel\DatabaseLess\Pool'])]
    #[TestWith(['App\Users\PDO'])]
    #[TestWith(['Doctrine\ORM\Mapping\Entity'])]
    #[TestWith(['Doctrine\DBAL\Types\Types'])]
    #[TestWith(['Doctrine\ODM\MongoDB\Mapping\Document'])]
    #[TestWith(['Doctrine\Common\Collections\Collection'])]
    #[TestWith(['Illuminate\Support\Collection'])]
    #[TestWith(['mysqli_connect'])]
    #[TestWith(['pg_query'])]
    #[TestWith(['strlen()'])]
    #[TestWith(['App\Users\pg_query()'])]
    public function testItIsNoStorage(string $name): void
    {
        self::assertFalse(Storage::has($name));
        self::assertFalse(Storage::gives($name));
    }

    #[TestWith(['Orbel\Database\Prunable'])]
    #[TestWith(['Orbel\Database\DatabaseException'])]
    #[TestWith(['Orbel\Database\DatabaseUrl'])]
    public function testANameOfTheModuleMayOpenNothing(string $name): void
    {
        self::assertTrue(Storage::has($name));
        self::assertFalse(Storage::gives($name));
    }

    #[TestWith(['Orbel\Doctrine\Entities', true])]
    #[TestWith(['orbel\database\database', true])]
    #[TestWith(['Orbel\Doctrine\Connection', false])]
    #[TestWith(['Orbel\Database\DatabaseUrl', false])]
    #[TestWith(['PDO', false])]
    public function testOnlyTheDatabaseAndTheEntitiesAreGiven(string $name, bool $expected): void
    {
        self::assertSame($expected, Storage::isHandle($name));
    }
}
