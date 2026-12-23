<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use InvalidArgumentException;
use Nyholm\Psr7\Response;
use Orbel\Http\ETag;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ETagTest extends TestCase
{
    public function testItIsAStrongTagOfTheBodyUnlessTheResponseHasOne(): void
    {
        self::assertSame('"RBNvo1WzZ4oRRq0W9-hkng"', ETag::of(new Response(200, [], '{}')));
        self::assertSame('"v7"', ETag::of(new Response(200, ['ETag' => '"v7"'], '{}')));
        self::assertSame('"v7-gzip"', ETag::gzip('"v7"'));
        self::assertSame('W/', ETag::gzip('W/'));
    }

    public function testIfNoneMatchComparesWeakly(): void
    {
        self::assertTrue(ETag::noneMatch('"a", W/"v7"', '"v7"'));
        self::assertTrue(ETag::noneMatch('"v7-gzip"', '"v7"'));
        self::assertTrue(ETag::noneMatch('W/"v7-gzip"', 'W/"v7"'));
        self::assertTrue(ETag::noneMatch('*', '"v7"'));
        self::assertFalse(ETag::noneMatch('"v8"', '"v7"'));
        self::assertFalse(ETag::noneMatch('', '"v7"'));
    }

    public function testIfMatchComparesStrongly(): void
    {
        self::assertTrue(ETag::match('"v7"', '"v7"'));
        self::assertTrue(ETag::match('"v7-gzip"', '"v7"'));
        self::assertFalse(ETag::match('W/"v7"', '"v7"'));
        self::assertFalse(ETag::match('"v7"', 'W/"v7"'));
        self::assertFalse(ETag::match('W/"v7"', 'W/"v7"'));
        self::assertTrue(ETag::match('*', 'W/"v7"'));
    }

    public function testATagMayHoldAComma(): void
    {
        self::assertTrue(ETag::match('"a,b" , "c"', '"a,b"'));
        self::assertTrue(ETag::match(', "x",, "a,b"', '"a,b"'));
        self::assertTrue(ETag::match("\"caf\xE9\"", "\"caf\xE9\""));
        self::assertFalse(ETag::match('"a,b"', '"b"'));
        self::assertFalse(ETag::match('"a,b"', '"a"'));
    }

    public function testAListIsReadUpToWhatIsNoTag(): void
    {
        self::assertTrue(ETag::match('"a", b, "c"', '"a"'));
        self::assertFalse(ETag::match('"a", b, "c"', '"c"'));
        self::assertFalse(ETag::match('x"a"', '"a"'));
        self::assertFalse(ETag::match('"a"b', '"a"'));
        self::assertFalse(ETag::match('w/"a"', '"a"'));
    }

    public function testAVersionIsAStrongTag(): void
    {
        self::assertSame(['"3"', '"a,b"', '""'], [ETag::version(3), ETag::version('a,b'), ETag::version('')]);
    }

    #[TestWith(['a b'])]
    #[TestWith(['a"b'])]
    #[TestWith(["a\n"])]
    #[TestWith(['3-gzip'])]
    public function testAVersionThatNoHeaderCanHoldIsRefused(string $version): void
    {
        $message = 'A version has no space, quote nor control character, nor -gzip at its end.';
        $this->expectExceptionObject(new InvalidArgumentException($message));

        ETag::version($version);
    }
}
