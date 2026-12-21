<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\Response;
use Orbel\Http\ETag;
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
}
