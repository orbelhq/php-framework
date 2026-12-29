<?php

declare(strict_types=1);

namespace Orbel\Tests\Http;

use LogicException;
use Orbel\Http\Json;
use Orbel\Number\Number;
use Orbel\Tests\Http\Library\Price;
use Orbel\Tests\Http\Library\SealedCode;
use Orbel\Tests\Http\Library\Shelf;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    public function testWritesAValueWithOneFieldWithoutAnObject(): void
    {
        self::assertSame('{"shelf":4,"other":null}', self::write(['shelf' => new Shelf(4), 'other' => null]));
    }

    public function testWritesANumberAsAText(): void
    {
        self::assertSame('{"weight":"1.25"}', self::write(['weight' => new Number('1.250')]));
    }

    public function testWritesTheFieldsThatTheProjectReceivesToBuildAValue(): void
    {
        self::assertSame('{"price":{"amount":12,"currency":"EUR"}}', self::write(['price' => new Price(12, 'EUR')]));
    }

    public function testRefusesAValueWhoseFieldCannotBeRead(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(SealedCode::class . ' hides a field of its constructor.');

        self::write(['code' => new SealedCode('known')]);
    }

    /** @param array<string, mixed> $fields */
    private static function write(array $fields): string
    {
        return Json::write((object) $fields);
    }
}
