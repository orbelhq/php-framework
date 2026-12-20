<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\ResponseSchema;
use Orbel\Tests\Fixtures\UserController;
use PHPUnit\Framework\TestCase;

final class ResponseSchemaTest extends TestCase
{
    public function testAResourceGivesItsFieldsAndAnExample(): void
    {
        $user = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
        ];
        $schema = ResponseSchema::of([UserController::class, 'show']);

        self::assertNotNull($schema);
        self::assertSame(['data'], array_keys((array) $schema['properties']));
        $data = self::at($schema, 'properties.data');

        self::assertSame($user, array_diff_key(is_array($data) ? $data : [], ['examples' => 1]));
        self::assertSame(1, self::at($schema, 'properties.data.examples.0.id'));
        self::assertIsString(self::at($schema, 'properties.data.examples.0.name'));
    }

    public function testAPageListsItsItemsWithTheMeta(): void
    {
        $schema = ResponseSchema::of([UserController::class, 'index']);

        self::assertSame('array', self::at($schema, 'properties.data.type'));
        self::assertSame('integer', self::at($schema, 'properties.meta.properties.total.type'));
    }

    public function testAClosureOrAnUnknownTypeHasNoSchema(): void
    {
        self::assertNull(ResponseSchema::of(static fn(): array => []));
        self::assertNull(ResponseSchema::of([UserController::class, 'destroy']));
    }

    public function testTheSampleFillsEachTypeOfField(): void
    {
        self::assertSame(
            ['price' => 9.5, 'available' => true, 'tags' => [], 'released_at' => '2026-12-31T10:00:00+00:00',
                'status' => 'draft', 'note' => 'Note', 'label' => 'Note'],
            self::at(ResponseSchema::of([GadgetController::class, 'show']), 'properties.data.examples.0'),
        );
    }

    public function testAModelThatNoSampleCanBuildHasNoSchema(): void
    {
        self::assertNull(ResponseSchema::of([GadgetController::class, 'part']));
    }

    private static function at(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
