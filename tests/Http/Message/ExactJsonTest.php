<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use JsonException;
use Orbel\Http\Message\ExactJson;
use Orbel\Validation\JsonNumber;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ExactJsonTest extends TestCase
{
    #[TestWith(['{}'], 'an empty object')]
    #[TestWith(['[[], {}]'], 'an empty list')]
    #[TestWith([' { "a" : [ 1 , -25 ,"b",true , false,null ] , "c":{"":0} } '], 'every type')]
    #[TestWith(["[1\n,\t2]\r\n"], 'spaces')]
    #[TestWith(['{"é":"\\u00e9\\ud83d\\ude00","\\u0061":1}'], 'letters')]
    #[TestWith(['"\\"\\\\"'], 'signs in a text')]
    #[TestWith(['{"a":"{\\"b\\": [1.5","c":"}"}'], 'JSON in a text')]
    #[TestWith(['{"a":1,"a":2}'], 'the same key twice')]
    #[TestWith(['{"0":1,"b":[{"d":"]"}]}'], 'a key that is a number')]
    public function testReadsWhatPhpReads(string $json): void
    {
        self::assertEquals(json_decode($json), ExactJson::read($json));
    }

    #[TestWith(['0.1234567890123456789'])]
    #[TestWith(['100.00'])]
    #[TestWith(['-0.05'])]
    #[TestWith(['12345678901234567890'])]
    #[TestWith(['1.5e-3'])]
    #[TestWith(['1E+400'])]
    public function testKeepsTheDigitsOfANumber(string $digits): void
    {
        self::assertEquals([new JsonNumber($digits)], ExactJson::read("[{$digits}]"));
    }

    #[TestWith([''])]
    #[TestWith(['{'])]
    #[TestWith(['[1,]'])]
    #[TestWith(['01'])]
    #[TestWith(['{"a":1}b'])]
    public function testRefusesWhatIsNotJson(string $text): void
    {
        $this->expectException(JsonException::class);

        ExactJson::read($text);
    }

    public function testRefusesATextThatIsTooDeep(): void
    {
        $this->expectException(JsonException::class);

        ExactJson::read(str_repeat('[', 5_000) . str_repeat(']', 5_000));
    }

    public function testGivesTheSameThingInArrays(): void
    {
        $json = '{"a":{"b":1.50,"c":[2,{"d":null}]}}';

        self::assertSame(['a' => ['b' => '1.50', 'c' => [2, ['d' => null]]]], ExactJson::readArrays($json));
    }

    public function testRefusesArraysOfASingleValue(): void
    {
        $this->expectException(JsonException::class);

        ExactJson::readArrays('"text"');
    }
}
