<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Error;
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
        $resource = self::at($schema, 'properties.data');

        self::assertSame($user, array_diff_key(is_array($resource) ? $resource : [], ['examples' => 1]));
        self::assertSame(1, self::at($schema, 'properties.data.examples.0.id'));
        self::assertIsString(self::at($schema, 'properties.data.examples.0.name'));
    }

    public function testAPageListsItsRowsWithTheMeta(): void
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
        self::assertNull(ResponseSchema::of([GadgetController::class, 'diary']));
        self::assertNull(ResponseSchema::of([GadgetController::class, 'level']));
    }

    public function testAFieldThatTheResourceNeedsStaysOfItsType(): void
    {
        self::assertSame(
            ['type' => 'string'],
            self::at(ResponseSchema::of([GadgetController::class, 'shout']), 'properties.data.properties.text'),
        );
    }

    public function testABugOfTheResourceIsNotHidden(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage('A bug of the application.');
        ResponseSchema::of([GadgetController::class, 'broken']);
    }

    public function testTheRowsOfARouteResourceComeAloneOrAsAPage(): void
    {
        $rules = ['title' => 'required|string'];
        $row = [
            'type' => 'object',
            'required' => ['id', 'title'],
            'properties' => ['id' => ['type' => 'integer'], 'title' => ['type' => 'string']],
        ];

        self::assertSame(['type' => 'object', 'properties' => ['data' => $row]], ResponseSchema::row($rules));
        $page = ResponseSchema::rows($rules);

        self::assertSame('object', self::at($page, 'type'));
        self::assertSame(['type' => 'array', 'items' => $row], self::at($page, 'properties.data'));
        $counts = (array) self::at($page, 'properties.meta.properties');

        self::assertSame(['page', 'per_page', 'total', 'last_page'], array_keys($counts));
    }

    private static function at(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }
}
