<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Schema;

use Orbel\Tests\Validation\Visits\ListVisitsInput;
use Orbel\Tests\Validation\Visits\PlanVisitInput;
use Orbel\Validation\Reader\TypeReader;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NamedSchemasTest extends TestCase
{
    private const string PLACE = '{"$ref":"#/components/schemas/Visit"}';

    /** @param array<string, mixed> $expected */
    #[DataProvider('fields')]
    public function testSaysWhatEachFieldAccepts(string $field, array $expected): void
    {
        $read = new TypeReader()->object(PlanVisitInput::class)->fields[$field] ?? self::fail("No {$field}.");
        $schema = $read->schema(self::named());

        self::assertSame($expected, json_decode((string) json_encode($schema), true));
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function fields(): iterable
    {
        $phone = ['type' => 'string', 'maxLength' => 10_000];

        yield 'a time' => ['startsAt', ['type' => 'string', 'format' => 'date-time']];
        yield 'a list' => ['phones', ['type' => 'array', 'items' => $phone, 'minItems' => 1, 'maxItems' => 3]];
        yield 'a text' => ['note', ['type' => 'string', 'minLength' => 1, 'maxLength' => 20]];
        yield 'a number' => ['guests', ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 1]];
        yield 'a boolean' => ['isUrgent', ['type' => 'boolean', 'default' => false]];
        yield 'an enum' => ['kind', ['type' => 'string', 'enum' => ['rent', 'sale'], 'default' => 'rent']];
        yield 'a choice' => ['language', ['type' => 'string', 'enum' => ['fr', 'en'], 'default' => 'fr']];
        yield 'a value without limits' => ['seats', ['type' => 'integer', 'format' => 'int64']];
        yield 'a decimal' => ['luggage', ['type' => 'string', 'format' => 'decimal']];
        yield 'a class' => ['period', ['$ref' => '#/components/schemas/Visit']];
    }

    public function testDescribesAClassOnce(): void
    {
        $named = self::named();
        $visits = new TypeReader(isText: true)->object(ListVisitsInput::class);
        $twice = [$visits->schema($named), $visits->schema($named)];

        self::assertSame('[' . self::PLACE . ',' . self::PLACE . ']', self::written($twice));
        self::assertSame(
            '{"Visit":{"type":"object","properties":{'
            . '"floor":{"type":"integer","enum":[0,1],"default":0},'
            . '"size":{"type":"integer","format":"int64","default":1},'
            . '"isUrgent":{"type":"boolean","default":false}},'
            . '"required":[],"additionalProperties":false}}',
            self::written($named->all()),
        );
    }

    public function testNamesAClassThatHoldsItself(): void
    {
        $named = self::named();
        $tree = static fn(): Schema => new Schema([
            'items' => $named->of(self::class, static fn(): Schema => new Schema()),
        ]);

        self::assertSame(self::PLACE, self::written($named->of(self::class, $tree)));
        self::assertSame('{"Visit":{"items":' . self::PLACE . '}}', self::written($named->all()));
    }

    public function testWritesAValueWhereItIs(): void
    {
        $named = self::named();
        $value = $named->inPlace(self::class, static fn(): Schema => new Schema(['type' => 'string']));

        self::assertSame('{"type":"string"}', self::written($value));
        self::assertSame('[]', self::written($named->all()));
    }

    public function testNamesAValueThatHoldsItself(): void
    {
        $named = self::named();
        $value = $named->inPlace(self::class, static fn(): Schema => new Schema([
            'items' => $named->inPlace(self::class, static fn(): Schema => new Schema()),
        ]));

        self::assertSame(self::PLACE, self::written($value));
        self::assertSame('{"Visit":{"items":' . self::PLACE . '}}', self::written($named->all()));
    }

    public function testNeverChangesANameAlreadyGiven(): void
    {
        $named = self::named();
        $named->of(self::class, static fn(): Schema => new Schema(['type' => 'string']));
        $other = $named->of(self::class, static fn(): Schema => new Schema(['type' => 'boolean']));

        self::assertSame('{"type":"boolean"}', self::written($other));
        self::assertSame('{"Visit":{"type":"string"}}', self::written($named->all()));
    }

    private static function named(): NamedSchemas
    {
        return new NamedSchemas(static fn(): string => 'Visit', '#/components/schemas/');
    }

    private static function written(mixed $schema): string
    {
        return json_encode($schema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
