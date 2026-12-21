<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\ResponseSchema;
use Orbel\Tests\Fixtures\JsonPath;
use Orbel\Tests\Fixtures\UserController;
use PHPUnit\Framework\TestCase;

final class ResponseSchemaShapeTest extends TestCase
{
    public function testEachSampleValueGivesItsType(): void
    {
        $schema = ResponseSchema::of([GadgetController::class, 'show']);

        self::assertSame('object', JsonPath::at($schema, 'type'));
        self::assertSame([
            'price' => ['type' => 'number'],
            'available' => ['type' => 'boolean'],
            'tags' => ['type' => 'array'],
            'released_at' => ['type' => 'string'],
            'status' => ['type' => 'string'],
            'note' => ['type' => ['string', 'null']],
            'label' => ['type' => 'string'],
        ], JsonPath::at($schema, 'properties.data.properties'));
    }

    public function testAFieldStaysOfItsTypeWhenTheResourceCannotRenderANullModelField(): void
    {
        self::assertSame(
            ['text' => ['type' => 'string']],
            JsonPath::at(ResponseSchema::of([GadgetController::class, 'memo']), 'properties.data.properties'),
        );
    }

    public function testThePageMetaHasItsFourCounts(): void
    {
        $schema = ResponseSchema::of([UserController::class, 'index']);
        $integer = ['type' => 'integer'];

        self::assertSame(
            ['type' => 'object', 'properties' => [
                'page' => $integer,
                'per_page' => $integer,
                'total' => $integer,
                'last_page' => $integer,
            ]],
            JsonPath::at($schema, 'properties.meta'),
        );
    }

    public function testAResourceWithoutExtendsRendersTheModelOfItsName(): void
    {
        self::assertSame([
            'type' => 'object',
            'properties' => ['kind' => ['type' => 'string'], 'gone' => ['type' => 'null']],
            'examples' => [['kind' => 'sensor', 'gone' => null]],
        ], JsonPath::at(ResponseSchema::of([SampleController::class, 'sensor']), 'properties.data'));
    }

    public function testTheModelNamedByExtendsGetsSampleTexts(): void
    {
        $sample = ['email' => 'ada@example.com', 'nickname' => 'Ada Lovelace', 'cover_title' => 'Cover title'];

        self::assertSame(
            [$sample],
            JsonPath::at(ResponseSchema::of([SampleController::class, 'profile']), 'properties.data.examples'),
        );
    }
}
