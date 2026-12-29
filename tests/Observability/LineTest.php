<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use ArrayObject;
use Orbel\Observability\Line;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LineTest extends TestCase
{
    public function testWritesFlatJsonOnOneLine(): void
    {
        $line = Line::of([
            'text' => 'Zoé /a',
            'number' => 12,
            'duration_ms' => 12.4,
            'done' => true,
            'parcel.id' => 'u-1',
        ]);

        $expected = '{"text":"Zoé /a","number":12,"duration_ms":12.4,"done":true,"parcel.id":"u-1"}';
        self::assertSame("{$expected}\n", $line);
    }

    public function testNeverWritesAnObject(): void
    {
        $line = Line::of(['key' => new ArrayObject(['s3cr3t']), 'body' => ['password' => 's3cr3t']]);

        self::assertSame('{"key":"[redacted]","body":"[redacted]"}' . "\n", $line);
    }

    #[DataProvider('traps')]
    public function testKeepsATrapInOneValue(string $trap): void
    {
        $line = Line::of(['path' => $trap, 'level' => 'info']);

        self::assertSame(1, substr_count($line, "\n"));
        self::assertSame(['path', 'level'], array_keys(self::read($line)));
    }

    /** @return iterable<string, array{string}> */
    public static function traps(): iterable
    {
        yield 'a second line' => ["/a\n{\"level\":\"error\"}"];
        yield 'another field' => ['","level":"error'];
        yield 'another separator of lines' => ["/a\u{2028}b"];
        yield 'not UTF-8' => ["/a\xFF\xC3"];
        yield 'a null byte' => ["/a\0b"];
    }

    public function testWritesANumberThatJsonDoesNotHave(): void
    {
        self::assertSame('{"a":"INF","b":"NaN"}' . "\n", Line::of(['a' => INF, 'b' => NAN]));
    }

    public function testKeepsAValueOfOneKibibyte(): void
    {
        self::assertSame(['a' => str_repeat('x', 1_024)], self::read(Line::of(['a' => str_repeat('x', 1_024)])));
    }

    #[DataProvider('longValues')]
    public function testCutsALongValueAndSaysIt(string $character): void
    {
        $fields = self::read(Line::of(['a' => str_repeat($character, 20_000)]));
        $kept = $fields['a'] ?? null;

        self::assertIsString($kept);
        self::assertTrue($fields['truncated'] ?? false);
        self::assertLessThanOrEqual(1_024, strlen($kept));
        self::assertSame('', str_replace($character, '', $kept));
    }

    /** @return iterable<string, array{string}> */
    public static function longValues(): iterable
    {
        yield 'one byte' => ['x'];
        yield 'two bytes' => ['é'];
        yield 'four bytes' => ['😀'];
        yield 'six bytes in JSON' => ["\x01"];
    }

    public function testNeverPassesFourKibibytes(): void
    {
        $line = Line::of(['level' => 'info', ...array_fill_keys(range('a', 'z'), str_repeat("\"\n", 2_000))]);
        $fields = self::read($line);

        self::assertLessThanOrEqual(4_096, strlen($line));
        self::assertSame('info', $fields['level'] ?? null);
        self::assertTrue($fields['truncated'] ?? false);
    }

    /** @return array<mixed> */
    private static function read(string $line): array
    {
        $fields = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($fields);

        return $fields;
    }
}
