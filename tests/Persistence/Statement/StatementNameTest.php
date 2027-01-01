<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Statement;

use Orbel\Persistence\Statement\StatementName;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StatementNameTest extends TestCase
{
    #[TestDox('Names "$sql" $name')]
    #[TestWith(['SELECT 1', 'SELECT'])]
    #[TestWith(["insert\ninto orders", 'INSERT'])]
    #[TestWith(['COMMIT', 'COMMIT'])]
    #[TestWith(['SET LOCAL lock_timeout = 5000; COMMIT', 'COMMIT'])]
    #[TestWith(['ROLLBACK', 'ROLLBACK'])]
    #[TestWith(['PRAGMA query_only = ON', 'PRAGMA'])]
    #[TestWith(['EXPLAIN SELECT 1', '_OTHER'])]
    public function testGivesOneWordOfAShortList(string $sql, string $name): void
    {
        self::assertSame($name, StatementName::of($sql));
    }
}
