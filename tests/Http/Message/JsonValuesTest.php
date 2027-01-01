<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use JsonException;
use Orbel\Http\Message\JsonValues;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JsonValuesTest extends TestCase
{
    #[TestDox('Lets $bytes bytes hold $values values')]
    #[TestWith([1_024, 50_000])]
    #[TestWith([1_048_576, 50_000])]
    #[TestWith([5_242_880, 250_000])]
    public function testFollowsTheSizeThatTheRouteAccepts(int $bytes, int $values): void
    {
        self::assertSame($values, JsonValues::mostIn($bytes));
    }

    #[TestWith(['{"a":[1,2]}', 4], 'numbers')]
    #[TestWith(['{"a":[{},{}]}', 6], 'empty objects')]
    #[TestWith(['{"a":"\\\\","b":[1,2]}', 5], 'after a text that ends with a backslash')]
    #[TestWith(['{"a":"[,,,,,,\\\\\",,,,,","b":"{{{{{"}', 3], 'signs in a text')]
    public function testCountsTheValues(string $json, int $values): void
    {
        self::assertFalse(JsonValues::areMoreThan($values, $json));
        self::assertTrue(JsonValues::areMoreThan($values - 1, $json));
    }

    #[TestWith(['[', 100_000], 'too deep')]
    #[TestWith(['1,', 60_000], 'not JSON')]
    public function testSaysFirstThatABodyCannotBeRead(string $sign, int $times): void
    {
        $this->expectException(JsonException::class);

        JsonValues::refuseTooMany(1_048_576, str_repeat($sign, $times), 65);
    }

    public function testIgnoresTheSignsOfALongText(): void
    {
        $json = '{"a":"' . str_repeat('\\",', 7_000_000) . '"}';

        self::assertFalse(JsonValues::areMoreThan(50_000, $json));
    }

    public function testCountsInLessThanASecondInATextThatNeverEnds(): void
    {
        $json = '{"a":' . str_repeat(',', 60_000) . '"' . str_repeat('\\"', 400_000);
        $start = hrtime(true);

        self::assertTrue(JsonValues::areMoreThan(50_000, $json));

        self::assertLessThan(1_000_000_000, hrtime(true) - $start);
    }
}
