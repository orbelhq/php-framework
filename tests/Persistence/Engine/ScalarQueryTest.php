<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\ScalarQuery;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ScalarQueryTest extends TestCase
{
    public function testGivesTheOnlyValue(): void
    {
        $server = TestDatabase::empty('sqlite:')->connection->engine->open();

        self::assertSame('3', ScalarQuery::value($server, 'SELECT 1 + 2'));
    }

    public function testRefusesAnAnswerWithoutAValue(): void
    {
        $this->expectExceptionObject(new UnexpectedValueException('The database did not answer: SELECT NULL'));

        ScalarQuery::value(TestDatabase::empty('sqlite:')->connection->engine->open(), 'SELECT NULL');
    }
}
