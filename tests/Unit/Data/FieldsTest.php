<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Fields;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class FieldsTest extends TestCase
{
    public function testTheFieldsAreTheInstancePropertiesInAList(): void
    {
        $fields = Fields::of(new ReflectionClass(Sticker::class));

        $names = array_map(static fn(ReflectionProperty $field): string => $field->name, $fields);

        self::assertSame(['label', 'shape'], $names);
        self::assertTrue(array_is_list($fields));
    }
}
