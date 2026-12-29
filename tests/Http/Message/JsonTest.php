<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use DateTimeImmutable;
use LogicException;
use Orbel\Domain\AggregateRoot;
use Orbel\Http\Message\Json;
use Orbel\Number\Number;
use Orbel\Tests\Routing\Library\Price;
use Orbel\Tests\Routing\Library\SealedCode;
use Orbel\Tests\Routing\Library\Shelf;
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
        $this->expectExceptionMessage(SealedCode::class . ' hides a field of its constructor, or has none.');

        self::write(['code' => new SealedCode('known')]);
    }

    public function testWritesATimeInUtc(): void
    {
        $time = new DateTimeImmutable('2027-01-05T10:00:00.5+01:00');

        self::assertSame('{"at":"2027-01-05T09:00:00.500Z"}', self::write(['at' => $time]));
    }

    public function testRefusesAnAggregate(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(C12)');

        self::write(['aggregate' => new class extends AggregateRoot {}]);
    }

    /** @param array<string, mixed> $fields */
    private static function write(array $fields): string
    {
        return Json::write((object) $fields);
    }
}
