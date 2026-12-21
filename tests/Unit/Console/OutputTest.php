<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Output;
use PHPUnit\Framework\TestCase;

final class OutputTest extends TestCase
{
    public function testATableColumnIsAsWideAsItsLongestCellInCharacters(): void
    {
        self::assertSame("éé   one\nabc  two\n", self::table([['éé', 'one'], ['abc', 'two']]));
    }

    public function testAnEmptyColumnTakesNoWidth(): void
    {
        self::assertSame("  one\n", self::table([['', 'one']]));
    }

    /**
     * @param list<list<string>> $rows
     */
    private static function table(array $rows): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        new Output($stream)->table($rows);

        return (string) stream_get_contents($stream, offset: 0);
    }
}
