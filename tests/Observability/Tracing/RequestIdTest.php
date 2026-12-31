<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Tracing;

use Orbel\Observability\Tracing\RequestId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestIdTest extends TestCase
{
    #[DataProvider('safeValues')]
    public function testKeepsASafeValue(string $received): void
    {
        self::assertSame($received, RequestId::from($received)->value);
    }

    /** @return iterable<string, array{string}> */
    public static function safeValues(): iterable
    {
        yield 'one character' => ['a'];
        yield 'every kind of character' => ['Demo_1.a-Z'];
        yield 'as long as possible' => [str_repeat('a', 64)];
    }

    #[DataProvider('unsafeValues')]
    public function testMakesANewOneInsteadOfAnUnsafeValue(string $received): void
    {
        $value = RequestId::from($received)->value;

        self::assertMatchesRegularExpression('/\A[A-Za-z0-9._-]{1,64}\z/', $value);
        self::assertNotSame($value, RequestId::from($received)->value);
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeValues(): iterable
    {
        yield 'none' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a space' => ['a b'];
        yield 'a line after' => ["demo\n"];
        yield 'an accent' => ['é'];
    }
}
