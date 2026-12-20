<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Data\Fake;
use Orbel\Routing\ResponseSchema;
use Orbel\Tests\Fixtures\UserController;
use PHPUnit\Framework\TestCase;

final class ResponseSchemaShapeTest extends TestCase
{
    public function testEachSampleValueGivesItsType(): void
    {
        $schema = ResponseSchema::of([GadgetController::class, 'show']);

        self::assertSame('object', self::at($schema, 'type'));
        self::assertSame([
            'price' => ['type' => 'number'],
            'available' => ['type' => 'boolean'],
            'tags' => ['type' => 'array'],
            'released_at' => ['type' => 'string'],
            'status' => ['type' => 'string'],
            'note' => ['type' => ['string', 'null']],
            'label' => ['type' => 'string'],
        ], self::at($schema, 'properties.data.properties'));
    }

    public function testAFieldStaysOfItsTypeWhenTheResourceCannotRenderANullModelField(): void
    {
        self::assertSame(
            ['text' => ['type' => 'string']],
            self::at(ResponseSchema::of([GadgetController::class, 'memo']), 'properties.data.properties'),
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
            self::at($schema, 'properties.meta'),
        );
    }

    public function testAResourceWithoutExtendsRendersTheModelOfItsName(): void
    {
        self::assertSame([
            'type' => 'object',
            'properties' => ['kind' => ['type' => 'string'], 'gone' => ['type' => 'null']],
            'examples' => [['kind' => 'thing', 'gone' => null]],
        ], self::at(ResponseSchema::of([SampleController::class, 'thing']), 'properties.data'));
    }

    public function testTheModelNamedByExtendsGetsSampleTexts(): void
    {
        $fake = new Fake();
        $sample = ['email' => $fake->email(), 'nickname' => $fake->name(), 'cover_title' => 'Cover title'];

        self::assertSame(
            [$sample],
            self::at(ResponseSchema::of([SampleController::class, 'profile']), 'properties.data.examples'),
        );
    }

    private static function at(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
