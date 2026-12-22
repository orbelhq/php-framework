<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Error;
use Orbel\Filesystem\Folders;
use Orbel\Routing\ResponseSchema;
use Orbel\Tests\Fixtures\Imports\AuthorController;
use Orbel\Tests\Fixtures\JsonPath;
use Orbel\Tests\Fixtures\UserController;
use Orbel\Tests\Fixtures\WrittenClass;
use Override;
use PHPUnit\Framework\TestCase;

final class ResponseSchemaTest extends TestCase
{
    /** The lines before a controller that a test writes. */
    private const string SCHEMAS_HEADER = "namespace Orbel\\Tests\\Schemas;\nuse LogicException;\n"
        . "use Orbel\\Data\\Model;\nuse Orbel\\Domain\\Paginated;\nuse Orbel\\Http\\Resource;\n";

    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-schema-' . bin2hex(random_bytes(4));
        Folders::create($this->folder, 0o700);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    public function testAResourceGivesItsFieldsAndAnExample(): void
    {
        $user = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
        ];
        $schema = ResponseSchema::of([UserController::class, 'show']);

        self::assertNotNull($schema);
        self::assertSame(['data'], array_keys((array) $schema['properties']));
        $resource = JsonPath::at($schema, 'properties.data');

        self::assertSame($user, array_diff_key(is_array($resource) ? $resource : [], ['examples' => 1]));
        self::assertSame(1, JsonPath::at($schema, 'properties.data.examples.0.id'));
        self::assertIsString(JsonPath::at($schema, 'properties.data.examples.0.name'));
    }

    public function testAPageListsItsRowsWithTheMeta(): void
    {
        $schema = ResponseSchema::of([UserController::class, 'index']);

        self::assertSame('array', JsonPath::at($schema, 'properties.data.type'));
        self::assertSame('integer', JsonPath::at($schema, 'properties.meta.properties.total.type'));
    }

    public function testAModelAndAResourceOfAnotherNamespaceAreReadThroughTheImports(): void
    {
        self::assertSame(
            ['id' => 1, 'name' => 'Ada Lovelace'],
            JsonPath::at(ResponseSchema::of([AuthorController::class, 'show']), 'properties.data.examples.0'),
        );
        $page = ResponseSchema::of([AuthorController::class, 'index']);

        self::assertSame('string', JsonPath::at($page, 'properties.data.items.properties.name.type'));
    }

    public function testAPageWithoutItsDocblockHasNoSchema(): void
    {
        $controller = WrittenClass::load(
            $this->folder,
            self::SCHEMAS_HEADER,
            "{name} {\n    public function index(): Paginated { throw new LogicException('Its type is read.'); }\n}",
        );

        self::assertNull(ResponseSchema::of([$controller, 'index']));
    }

    public function testAResourceWithoutItsDocblockDescribesTheModelOfItsName(): void
    {
        $controller = WrittenClass::load($this->folder, self::SCHEMAS_HEADER, <<<'PHP'
            {name} {
                public function show(): Lamp{name}Resource { throw new LogicException('Its type is read.'); }
            }
            #[Model]
            final class Lamp{name} { public int $id; }
            final class Lamp{name}Resource extends Resource {
                public function toArray(): array { return ['id' => $this->model->id]; }
            }
            PHP);

        $schema = ResponseSchema::of([$controller, 'show']);

        self::assertSame(['id' => 1], JsonPath::at($schema, 'properties.data.examples.0'));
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
            JsonPath::at(ResponseSchema::of([GadgetController::class, 'show']), 'properties.data.examples.0'),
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
            JsonPath::at(ResponseSchema::of([GadgetController::class, 'shout']), 'properties.data.properties.text'),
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

        self::assertSame('object', JsonPath::at($page, 'type'));
        self::assertSame(['type' => 'array', 'items' => $row], JsonPath::at($page, 'properties.data'));
        $counts = (array) JsonPath::at($page, 'properties.meta.properties');

        self::assertSame(['page', 'per_page', 'total', 'last_page'], array_keys($counts));
    }
}
