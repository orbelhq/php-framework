<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Problem;
use PHPUnit\Framework\TestCase;

final class IncomingBodyTest extends TestCase
{
    public function testIsReadAgainFromItsStart(): void
    {
        $body = IncomingBody::of('Paid');

        self::assertSame([['Paid'], ['Paid']], [[...$body->pieces(4)], [...$body->pieces(4)]]);
    }

    public function testGivesALargeBodyPieceByPiece(): void
    {
        $sizes = array_map(strlen(...), iterator_to_array(IncomingBody::of(str_repeat('a', 200_000))->pieces(200_000)));

        self::assertSame(200_000, array_sum($sizes));
        self::assertLessThanOrEqual(65_536, max(0, ...$sizes));
    }

    public function testRefusesOneByteTooMany(): void
    {
        $this->expectExceptionObject(Problem::tooLarge());

        IncomingBody::of('Paid')->pieces(3)->current();
    }
}
