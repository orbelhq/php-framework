<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Logging;

use ArrayObject;
use Orbel\Observability\Logging\JsonLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonLineTest extends TestCase
{
    public function testWritesFlatJsonOnOneLine(): void
    {
        $line = JsonLine::of([
            'text' => 'Zoé /a',
            'number' => 12,
            'duration_ms' => 12.4,
            'done' => true,
            'parcel.id' => 'u-1',
        ]);

        $expected = '{"text":"Zoé /a","number":12,"duration_ms":12.4,"done":true,"parcel.id":"u-1"}';
        self::assertSame("{$expected}\n", $line);
    }

    public function testWritesNothingAsNull(): void
    {
        self::assertSame('{"a":null}' . "\n", JsonLine::of(['a' => null]));
    }

    public function testNeverWritesAnObject(): void
    {
        $line = JsonLine::of(['key' => new ArrayObject(['s3cr3t']), 'body' => ['password' => 's3cr3t']]);

        self::assertSame('{"key":"[redacted]","body":"[redacted]"}' . "\n", $line);
    }

    #[DataProvider('traps')]
    public function testKeepsATrapInOneValue(string $trap): void
    {
        $line = JsonLine::of(['path' => $trap, 'level' => 'info']);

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
        self::assertSame('{"a":"INF","b":"NaN"}' . "\n", JsonLine::of(['a' => INF, 'b' => NAN]));
    }

    public function testKeepsAValueOfOneKibibyte(): void
    {
        self::assertSame(['a' => str_repeat('x', 1_024)], self::read(JsonLine::of(['a' => str_repeat('x', 1_024)])));
    }

    #[DataProvider('longValues')]
    public function testCutsALongValueAndSaysIt(string $character): void
    {
        $fields = self::read(JsonLine::of(['a' => str_repeat($character, 20_000)]));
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

    public function testFillsALineToItsLimitAndSaysThatItIsCut(): void
    {
        $names = array_map(static fn(int $number): string => "field_{$number}", range(1, 500));
        $line = JsonLine::of(array_fill_keys($names, 'abc'));

        self::assertGreaterThan(4_070, strlen($line));
        self::assertLessThanOrEqual(4_096, strlen($line));
        self::assertTrue(self::read($line)['truncated'] ?? null);
    }

    public function testAFieldNeverSaysThatTheLineIsWhole(): void
    {
        $line = JsonLine::of(['truncated' => false, 'a' => str_repeat('x', 2_000)]);

        self::assertSame(1, substr_count($line, '"truncated"'));
        self::assertTrue(self::read($line)['truncated'] ?? null);
    }

    public function testNeverPassesFourKibibytes(): void
    {
        $line = JsonLine::of(['level' => 'info', ...array_fill_keys(range('a', 'z'), str_repeat("\"\n", 2_000))]);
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
