<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\ScalarQuery;
use PDO;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ScalarQueryTest extends TestCase
{
    public function testGivesTheOnlyValue(): void
    {
        self::assertSame('3', ScalarQuery::value(new PDO('sqlite::memory:'), 'SELECT 1 + 2'));
    }

    public function testRefusesAnAnswerWithoutAValue(): void
    {
        $this->expectExceptionObject(new UnexpectedValueException('The database did not answer: SELECT NULL'));

        ScalarQuery::value(new PDO('sqlite::memory:'), 'SELECT NULL');
    }
}
