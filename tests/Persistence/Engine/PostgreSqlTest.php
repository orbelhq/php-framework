<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PostgreSqlTest extends TestCase
{
    #[TestDox('Reads the state $state as $failure')]
    #[TestWith(['23505', Failure::Duplicate])]
    #[TestWith(['40P01', Failure::Deadlock])]
    #[TestWith(['22P02', Failure::WrongValue])]
    #[TestWith(['55P03', Failure::LockTimeout])]
    #[TestWith(['57P01', Failure::ConnectionLost])]
    #[TestWith(['42P01', Failure::MissingTable])]
    public function testKnowsWhyAStatementFailed(string $state, Failure $failure): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@db/shop', []);

        self::assertSame($failure, $engine->failure(new SqlError($state, 'It failed.')));
    }

    #[TestDox('Sorts the texts of $column as the two other databases do')]
    #[TestWith(['title VARCHAR(200)'])]
    #[TestWith(['title TEXT'])]
    public function testSortsTheTextsAsTheTwoOtherDatabases(string $column): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@db/shop', []);
        $files = ["ALTER TABLE books ADD {$column}", "ALTER TABLE books ADD {$column};"];

        self::assertSame([
            "ALTER TABLE books ADD {$column} COLLATE \"C\"",
            "ALTER TABLE books ADD {$column} COLLATE \"C\";",
        ], array_merge(...array_map($engine->steps(...), $files)));
    }
}
