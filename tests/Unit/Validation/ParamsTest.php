<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Validation\ParamsReader;
use Orbel\Validation\Types\TypeNames;
use Orbel\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ParamsTest extends TestCase
{
    #[TestWith(['text', 'abc'])]
    #[TestWith(['text', 'éà'])]
    #[TestWith(['email', 'ada@example.com'])]
    #[TestWith(['url', 'HTTPS://example.com/a?b=c'])]
    #[TestWith(['uuid', '0b0e7c1e-52b1-4a50-9d0e-0C5D5C9F0A01'])]
    #[TestWith(['day', '2028-02-29'])]
    #[TestWith(['size', 'm'])]
    #[TestWith(['count', 10])]
    #[TestWith(['price', 1.5])]
    #[TestWith(['isNew', false])]
    #[TestWith(['ids', [1, 2]])]
    #[TestWith(['email', "o'neil.b+c@mail.xn--bcher-kva.eu"])]
    #[TestWith(['email', null])]
    public function testAValueThatFitsIsGiven(string $field, mixed $value): void
    {
        self::assertSame($value, iterator_to_array(EveryParams::of([$field => $value]))[$field]);
    }

    #[TestWith(['text', 'a', 'must be at least 2 characters'])]
    #[TestWith(['text', 'éàèù', 'must be at most 3 characters'])]
    #[TestWith(['text', 12, 'must be a string'])]
    #[TestWith(['text', null, 'must not be null'])]
    #[TestWith(['email', 'ada', 'must be a valid email address'])]
    #[TestWith(['email', 'ada@localhost', 'must be a valid email address'])]
    #[TestWith(['email', 'ada@[127.0.0.1]', 'must be a valid email address'])]
    #[TestWith(['email', "ada@example.com\n", 'must be a valid email address'])]
    #[TestWith(['url', 'ftp://example.com', 'must be a valid http or https URL'])]
    #[TestWith(['url', 'javascript:alert(1)//https://', 'must be a valid http or https URL'])]
    #[TestWith(['uuid', "0b0e7c1e-52b1-4a50-9d0e-0c5d5c9f0a01\n", 'must be a UUID'])]
    #[TestWith(['day', '2026-02-30', 'must be a date such as 2026-12-31'])]
    #[TestWith(['count', 0, 'must be at least 1'])]
    #[TestWith(['count', 11, 'must be at most 10'])]
    #[TestWith(['count', '3', 'must be an integer'])]
    #[TestWith(['price', '1.5', 'must be a number'])]
    #[TestWith(['isNew', 'true', 'must be a boolean'])]
    #[TestWith(['at', '2026-02-30T10:00:00Z', 'must be a date and time such as 2026-12-31T20:00:00Z'])]
    #[TestWith(['at', '2026-02-20', 'must be a date and time such as 2026-12-31T20:00:00Z'])]
    #[TestWith(['colour', 'green', 'must be one of: red, blue'])]
    #[TestWith(['size', 'l', 'must be one of: s, m'])]
    #[TestWith(['ids', [1, 2, 3], 'must be at most 2 items'])]
    #[TestWith(['ids', ['a' => 1], 'must be an array'])]
    #[TestWith(['home', [1], 'must be an object'])]
    #[TestWith(['home', 'Paris', 'must be an object'])]
    public function testAnotherValueIsRefusedWithItsReason(string $field, mixed $value, string $reason): void
    {
        self::assertSame([$field => ["The {$field} field {$reason}."]], self::errors([$field => $value]));
    }

    public function testEveryWrongFieldIsNamedByItsPath(): void
    {
        self::assertSame([
            'ids.1' => ['The ids.1 field must be an integer.'],
            'addresses.0.city' => ['The addresses.0.city field must be at least 2 characters.'],
            'addresses.1.city' => ['The addresses.1.city field is required.'],
            'home' => ['The home field must be an object.'],
        ], self::errors(['ids' => [1, 'b'], 'addresses' => [['city' => 'A'], (object) []], 'home' => []]));
    }

    public function testAValueTakesTheTypeOfItsProperty(): void
    {
        $params = EveryParams::of([
            'email' => 'ADA@Example.com',
            'price' => 3,
            'at' => '2026-12-31T20:00:00+02:00',
            'colour' => 'blue',
            'home' => ['city' => 'Paris', 'ignored' => 1],
            'addresses' => [['city' => 'Lomé']],
        ]);

        self::assertSame(
            ['ada@example.com', 3.0, Colour::Blue, 'Paris', 'Lomé'],
            [$params->email, $params->price, $params->colour, $params->home?->city, $params->addresses[0]->city ?? ''],
        );
        self::assertEquals(new DateTimeImmutable('2026-12-31T18:00:00Z'), $params->at);
    }

    #[TestWith(['count', '7', 7])]
    #[TestWith(['price', '1.5', 1.5])]
    #[TestWith(['price', '-1e3', -1000.0])]
    #[TestWith(['isNew', 'true', true])]
    #[TestWith(['isNew', 'false', false])]
    public function testTheTextOfAQueryIsReadAsTheTypeOfItsField(string $field, string $text, mixed $value): void
    {
        $params = new ParamsReader(EveryParams::class)->read([$field => $text], true);

        self::assertSame($value, iterator_to_array($params)[$field]);
    }

    #[TestWith(['count', '7.5'])]
    #[TestWith(['count', '007x'])]
    #[TestWith(['count', '+7'])]
    #[TestWith(['price', 'much'])]
    #[TestWith(['price', '.5'])]
    #[TestWith(['price', '+1.5'])]
    #[TestWith(['price', '01.5'])]
    #[TestWith(['price', ' 1.5'])]
    #[TestWith(['isNew', 'yes'])]
    public function testAnotherTextOfAQueryIsRefused(string $field, string $text): void
    {
        $this->expectException(ValidationException::class);

        new ParamsReader(EveryParams::class)->read([$field => $text], true);
    }

    public function testPartialParamsAreOnlyTheFieldsSent(): void
    {
        self::assertSame([], iterator_to_array(PatchParams::of([])));
        self::assertSame(['note' => null], iterator_to_array(PatchParams::of(['note' => null])));
        self::assertArrayNotHasKey('required', new ParamsReader(PatchParams::class)->schema());
    }

    public function testTheSchemaSaysTheTypesTheRulesAndTheDefaults(): void
    {
        $city = ['type' => 'object', 'properties' => ['city' => ['type' => 'string', 'minLength' => 2]]]
            + ['required' => ['city']];
        $schema = new ParamsReader(EveryParams::class)->schema();

        self::assertEquals(['type' => 'object', 'properties' => [
            'text' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 3, 'default' => 'ab'],
            'email' => ['type' => ['string', 'null'], 'format' => 'email'],
            'url' => ['type' => ['string', 'null'], 'format' => 'uri'],
            'uuid' => ['type' => ['string', 'null'], 'format' => 'uuid'],
            'day' => ['type' => ['string', 'null'], 'format' => 'date'],
            'size' => ['type' => ['string', 'null'], 'enum' => ['s', 'm', null]],
            'count' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 10],
            'price' => ['type' => ['number', 'null']],
            'isNew' => ['type' => ['boolean', 'null']],
            'at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
            'colour' => ['type' => ['string', 'null'], 'enum' => ['red', 'blue', null]],
            'ids' => ['type' => ['array', 'null'], 'items' => ['type' => 'integer'], 'maxItems' => 2],
            'addresses' => ['type' => ['array', 'null'], 'items' => $city],
            'home' => ['type' => ['object', 'null']] + $city,
        ]], $schema);
    }

    public function testATypeThatNoInputHasStopsTheStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A field cannot be of type "stdClass": use string, int, float, bool, ');

        TypeNames::typeOf(stdClass::class);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, list<string>>
     */
    private static function errors(array $values): array
    {
        try {
            EveryParams::of($values);
        } catch (ValidationException $error) {
            return $error->errors;
        }

        return [];
    }
}
