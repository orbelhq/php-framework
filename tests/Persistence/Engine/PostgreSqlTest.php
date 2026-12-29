<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Failure;
use Orbel\Tests\Persistence\Refusal;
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

        self::assertSame($failure, $engine->failure(Refusal::ofPostgreSql($state)));
    }
}
