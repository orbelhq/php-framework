<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Codec;

use JsonException;
use Orbel\Codec\Json;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    public function testAnyJsonValueIsParsedWithObjectsAsArrays(): void
    {
        self::assertSame(7, Json::parse('7'));
        self::assertSame(['a' => [1]], Json::parse('{"a": [1]}'));
        $this->expectException(JsonException::class);
        Json::parse('{');
    }

    public function testJsonOfAnotherTypeThanAnArrayIsNotDecoded(): void
    {
        self::assertSame([1, 2], Json::decode('[1, 2]'));

        $this->expectExceptionObject(new JsonException('The JSON is not an object or an array.'));
        Json::decode('"Ada"');
    }

    public function testTheJsonOfAClientNestsLessThanADocumentOfTheProject(): void
    {
        $deep = str_repeat('[', 33) . str_repeat(']', 33);

        self::assertCount(1, Json::decode($deep));
        self::assertIsArray(Json::parseInput(substr($deep, 1, -1)));
        $this->expectException(JsonException::class);
        Json::parseInput($deep);
    }

    public function testAnObjectOfAClientIsNoList(): void
    {
        self::assertEquals([(object) ['0' => 'a'], (object) [], []], Json::parseInput('[{"0": "a"}, {}, []]'));
    }

    public function testTextIsWrittenAsItIsAndAFloatKeepsItsFraction(): void
    {
        self::assertSame('{"path":"/é","price":9.0}', Json::encode(['path' => '/é', 'price' => 9.0]));
        self::assertSame("\"\u{FFFD}\"", Json::encodeAnyText("\xff"));
        $this->expectException(JsonException::class);
        Json::encode("\xff");
    }
}
