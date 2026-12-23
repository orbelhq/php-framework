<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Hold;
use PHPUnit\Framework\TestCase;

final class HoldTest extends TestCase
{
    public function testOnlyAChangeOnPostgresqlLetsARowThatRefersToItsOwnIn(): void
    {
        self::assertSame(' FOR NO KEY UPDATE', Hold::Change->sql('pgsql'));
        self::assertSame(' FOR UPDATE', Hold::Delete->sql('pgsql'));
        self::assertSame(' FOR UPDATE', Hold::Change->sql('mysql'));
        self::assertSame('', Hold::Change->sql('sqlite'));
    }
}
