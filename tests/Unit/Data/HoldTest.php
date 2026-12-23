<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Hold;
use Orbel\Database\Dialect;
use PHPUnit\Framework\TestCase;

final class HoldTest extends TestCase
{
    public function testOnlyAChangeOnPostgresqlLetsARowThatRefersToItsOwnIn(): void
    {
        self::assertSame(' FOR NO KEY UPDATE', Hold::Change->sql(Dialect::Postgres));
        self::assertSame(' FOR UPDATE', Hold::Delete->sql(Dialect::Postgres));
        self::assertSame(' FOR UPDATE', Hold::Change->sql(Dialect::Mysql));
        self::assertSame('', Hold::Change->sql(Dialect::Sqlite));
    }
}
