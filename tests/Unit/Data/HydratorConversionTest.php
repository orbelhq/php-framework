<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use JsonException;
use Orbel\Data\Hydrator;
use Orbel\Data\ModelException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class HydratorConversionTest extends TestCase
{
    private const array READING = [
        'count' => 0, 'ratio' => 0, 'on' => true, 'tags' => [], 'level' => 1, 'code' => '', 'raw' => null,
    ];

    public function testTheTextOfASqlRowBecomesTheTypesOfTheModel(): void
    {
        $reading = new Hydrator(Reading::class)->hydrate([
            'count' => '7',
            'ratio' => '2.5',
            'on' => 1,
            'tags' => '["a",{"b":1}]',
            'level' => '2',
            'code' => '42',
            'raw' => ['kept'],
            'note' => null,
        ]);

        self::assertSame(
            [7, 2.5, true, ['a', ['b' => 1]], Level::High, '42', ['kept'], null],
            [$reading->count, $reading->ratio, $reading->on, $reading->tags, $reading->level, $reading->code,
                $reading->raw, $reading->note],
        );
    }

    public function testAnIntegerEnumReadsItsCaseFromAnInteger(): void
    {
        $reading = new Hydrator(Reading::class)->hydrate([
            'count' => 0, 'ratio' => 3, 'on' => '0', 'tags' => [], 'level' => 1, 'code' => 'x', 'raw' => null,
        ]);

        self::assertSame(
            [0, 3.0, false, Level::Low],
            [$reading->count, $reading->ratio, $reading->on, $reading->level],
        );
    }

    public function testTextThatIsNoCaseOfAnIntegerEnumIsAModelError(): void
    {
        $this->expectExceptionObject(new ModelException(
            'The field "level" cannot be converted: '
            . Level::class . '::from(): Argument #1 ($value) must be of type int, string given',
        ));

        new Hydrator(Reading::class)->hydrate([
            'count' => 0, 'ratio' => 0, 'on' => true, 'tags' => [], 'level' => 'high', 'code' => '', 'raw' => 1,
        ]);
    }

    public function testAModelWithoutConstructorNeedsNoField(): void
    {
        self::assertInstanceOf(stdClass::class, new Hydrator(stdClass::class)->hydrate(['ignored' => 1]));
    }

    public function testAConversionErrorKeepsItsCause(): void
    {
        try {
            new Hydrator(Reading::class)->hydrate([
                'count' => 0, 'ratio' => 0, 'on' => true, 'tags' => '[', 'level' => 1, 'code' => '', 'raw' => 1,
            ]);
            self::fail('The JSON should be refused.');
        } catch (ModelException $error) {
            self::assertSame(0, $error->getCode());
            self::assertInstanceOf(JsonException::class, $error->getPrevious());
        }
    }

    #[TestWith(['7.5'])]
    #[TestWith([7.5])]
    public function testANumberWithAFractionIsNoInteger(mixed $count): void
    {
        $this->expectExceptionObject(
            new ModelException('The field "count" cannot be converted: the number is not an integer'),
        );

        new Hydrator(Reading::class)->hydrate(['count' => $count] + self::READING);
    }

    public function testAnIntegralNumberIsAnInteger(): void
    {
        self::assertSame(7, new Hydrator(Reading::class)->hydrate(['count' => '7.0'] + self::READING)->count);
    }

    /**
     * @param array<string, mixed> $field
     */
    #[TestWith([['count' => '7.5abc']])]
    #[TestWith([['count' => 'abc']])]
    #[TestWith([['ratio' => 'abc']])]
    #[TestWith([['on' => []]])]
    #[TestWith([['level' => 2.0]])]
    public function testAScalarPhpCannotConvertIsAModelError(array $field): void
    {
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage(Reading::class . ' cannot be built: ');

        new Hydrator(Reading::class)->hydrate($field + self::READING);
    }

    public function testABooleanFollowsTheConversionOfPhp(): void
    {
        $hydrator = new Hydrator(Reading::class);

        self::assertFalse($hydrator->hydrate(['on' => ''] + self::READING)->on);
        self::assertTrue($hydrator->hydrate(['on' => 'false'] + self::READING)->on);
    }
}
