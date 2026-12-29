<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use JsonException;
use Orbel\Http\Message\JsonBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JsonBodyTest extends TestCase
{
    #[DataProvider('goodBodies')]
    public function testReadsOneObject(string $text): void
    {
        self::assertEquals(json_decode($text, false, 512, JSON_THROW_ON_ERROR), JsonBody::read($text));
    }

    /** @return iterable<string, array{string}> */
    public static function goodBodies(): iterable
    {
        yield 'empty' => ['{}'];
        yield 'the same key in two objects' => ['{"a": {"b": 1}, "c": [{"b": 1}, {"b": 2}], "b": 3}'];
        yield 'a key that is also a value' => ['{"a": "b", "b": "a"}'];
        yield 'signs in a text' => ['{"a": "{\"a\": 1, \"a\": 2}\\\\", "b": "]:"}'];
        yield 'keys that look alike' => ['{"1": 1, "01": 1, "a": 1, "A": 1}'];
        yield 'as deep as possible' => [self::nested(64)];
    }

    #[DataProvider('badBodies')]
    public function testRefusesTheRest(string $text): void
    {
        $this->expectException(JsonException::class);

        JsonBody::read($text);
    }

    /** @return iterable<string, array{string}> */
    public static function badBodies(): iterable
    {
        yield 'nothing' => [''];
        yield 'not JSON' => ['{a: 1}'];
        yield 'a list' => ['[]'];
        yield 'a text' => ['"a"'];
        yield 'more after' => ['{} {}'];
        yield 'a comma at the end' => ['{"a": 1,}'];
        yield 'not UTF-8' => ["{\"a\": \"\xFF\"}"];
        yield 'one level too many' => [self::nested(65)];
        yield 'a key twice' => ['{"a": 1, "a": 1}'];
        yield 'a key twice, with other keys between' => ['{"a": {"b": [1]}, "c": "a", "a": 1}'];
        yield 'a key twice, inside' => ['{"a": [{"b": 1, "b": 2}]}'];
        yield 'a key twice, with an escape' => ['{"a": 1, "\u0061": 2}'];
        yield 'an accent twice, with an escape' => ['{"é": 1, "\u00e9": 2}'];
    }

    public function testReadsALargeBodyWithoutKeepingItsPieces(): void
    {
        $text = '{"a": [' . implode(',', array_fill(0, 500_000, '[]')) . ']}';
        memory_reset_peak_usage();
        json_decode($text);
        $needed = memory_get_peak_usage();

        memory_reset_peak_usage();
        JsonBody::read($text);

        self::assertLessThan($needed + 1_000_000, memory_get_peak_usage());
    }

    #[TestWith(['\n'], 'an escape')]
    #[TestWith(['\"'], 'a quote')]
    #[TestWith(['\\\\'], 'a backslash')]
    public function testSeesAKeyTwiceAfterALongTextWithEscapes(string $escape): void
    {
        $this->expectException(JsonException::class);

        JsonBody::read('{"a": "' . str_repeat($escape, 2_000_000) . '", "b": 1, "b": 2}');
    }

    private static function nested(int $levels): string
    {
        return str_repeat('{"a":', $levels - 1) . '{}' . str_repeat('}', $levels - 1);
    }
}
