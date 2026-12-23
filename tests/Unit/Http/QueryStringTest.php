<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\QueryString;
use PHPUnit\Framework\TestCase;

final class QueryStringTest extends TestCase
{
    public function testARepeatedNameGivesAllItsValuesOrTheLastOne(): void
    {
        $query = new QueryString('tags=a&tags=b%2Cc&&sort=id&sort=-id');

        self::assertSame(['a', 'b,c'], $query->all('tags'));
        self::assertSame('-id', $query->last('sort'));
    }

    public function testAnEmptyValueIsNone(): void
    {
        $query = new QueryString('q=a&q=&n=&flag');

        self::assertSame(['a', null, null], [$query->last('q'), $query->last('n'), $query->all('flag')]);
    }

    public function testBracketsMeanNothing(): void
    {
        $query = new QueryString('tags[]=a&tags%5B%5D=b&first.name=Ada+L');

        self::assertSame([null, ['a', 'b']], [$query->all('tags'), $query->all('tags[]')]);
        self::assertSame('Ada L', $query->last('first.name'));
    }

    public function testWhatIsWrittenIsReadAgain(): void
    {
        $text = QueryString::write(['tags' => ['a&b', 'c d'], 'é' => ['='], 'none' => []]);

        self::assertSame('tags=a%26b&tags=c%20d&%C3%A9=%3D', $text);
        self::assertSame(['a&b', 'c d'], new QueryString($text)->all('tags'));
    }
}
