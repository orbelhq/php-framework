<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use JsonException;
use Orbel\Data\Hydrator;
use Orbel\Data\ModelException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class HydratorConversionTest extends TestCase
{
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
}
