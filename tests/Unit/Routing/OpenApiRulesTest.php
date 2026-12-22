<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\FieldSchema;
use Orbel\Routing\OpenApi;
use Orbel\Routing\ResponseSchema;
use Orbel\Routing\Router;
use Orbel\Routing\SchemaRules;
use Orbel\Tests\Fixtures\JsonPath;
use PHPUnit\Framework\TestCase;

final class OpenApiRulesTest extends TestCase
{
    private const array SCHEMA = [
        'type' => 'object',
        'required' => ['title'],
        'properties' => [
            'age' => ['type' => ['null', 'integer'], 'minimum' => 0, 'maximum' => 120],
            'title' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 80, 'enum' => ['a', 1, null, []]],
            'tags' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3],
            'site' => ['format' => 'uri'],
            'starts_at' => ['type' => 'string', 'format' => 'date-time'],
            'photo' => ['type' => 'string', 'format' => 'binary'],
            'price' => ['type' => 'number', 'minimum' => 1.5],
            'secret' => ['type' => 'string', 'format' => 'password'],
            'odd' => 'not a schema',
            'code' => ['type' => 'integer', 'format' => 'uuid'],
        ],
    ];

    private const array RULES = [
        'age' => 'nullable|integer|min:0|max:120',
        'title' => 'required|string|min:2|max:80|in:a,1',
        'tags' => 'array|min:1|max:3',
        'site' => 'url',
        'starts_at' => 'datetime',
        'photo' => 'file',
        'price' => 'numeric|min:1.5',
        'secret' => 'string',
        'odd' => 'string',
        'code' => 'uuid',
    ];

    private const array BODY = [
        'type' => 'object',
        'properties' => [
            'price' => ['type' => 'number', 'minimum' => 1.5, 'maximum' => 10],
            'slot' => ['type' => 'string', 'enum' => ['10:30', '11:00']],
            'at' => ['type' => 'string', 'format' => 'date-time'],
            'size' => ['type' => 'integer', 'enum' => [1, 2]],
            'rate' => ['type' => 'number', 'enum' => [0.5, 1]],
        ],
        'required' => ['price'],
    ];

    public function testASchemaTurnsBackIntoTheRulesItDescribes(): void
    {
        self::assertSame(self::RULES, SchemaRules::of(self::SCHEMA));
    }

    public function testRulesBecomeTheSchemaOfTheirFields(): void
    {
        $body = JsonPath::at(self::gadgetsDocument(), 'paths./items.post.requestBody.content.application/json.schema');

        self::assertSame(self::BODY, $body);
    }

    public function testAListDescribesItsElements(): void
    {
        $route = new Router()->post('/orders', static fn(): array => [])->rules([
            'lines' => 'required|nullable|array|min:1|max:50',
            'lines.*.product_id' => 'required|integer|exists:products',
            'lines.*.note' => 'string|max:80',
        ]);
        $fields = ['product_id' => ['type' => 'integer'], 'note' => ['type' => 'string', 'maxLength' => 80]];

        self::assertSame([
            'type' => 'object',
            'properties' => ['lines' => [
                'type' => ['array', 'null'],
                'minItems' => 1,
                'maxItems' => 50,
                'items' => ['type' => 'object', 'properties' => $fields, 'required' => ['product_id']],
            ]],
            'required' => ['lines'],
        ], OpenApi::inputSchema($route));
    }

    public function testAFileRuleBecomesAMultipartField(): void
    {
        self::assertSame(
            ['photo' => ['type' => 'string', 'format' => 'binary', 'description' => 'At most 512 KB']],
            JsonPath::at(
                self::gadgetsDocument(),
                'paths./photos.post.requestBody.content.multipart/form-data.schema.properties',
            ),
        );
    }

    public function testACreationAnswersTheSchemaOfItsReturnType(): void
    {
        self::assertSame(
            ['application/json' => ['schema' => ResponseSchema::of([GadgetController::class, 'show'])]],
            JsonPath::at(self::gadgetsDocument(), 'paths./items.post.responses.201.content'),
        );
    }

    public function testABoundThatIsNotANumberIsLeftOut(): void
    {
        self::assertSame(['required' => false, 'schema' => ['type' => 'string']], FieldSchema::field('string|max:abc'));
    }

    public function testEveryErrorPointsToTheProblemComponent(): void
    {
        $document = new OpenApi()->document(new Router()->routes, 'API', '1');

        $problem = ['$ref' => '#/components/schemas/Problem'];

        $content = 'components.responses.Problem.content.application/problem+json';

        self::assertSame($problem, JsonPath::at($document, $content . '.schema'));
        self::assertSame(['type', 'title', 'status'], JsonPath::at($document, 'components.schemas.Problem.required'));
        self::assertSame(
            ['type' => 'array', 'items' => ['type' => 'string']],
            JsonPath::at($document, 'components.schemas.Problem.properties.errors.additionalProperties'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function gadgetsDocument(): array
    {
        $router = new Router();
        $router->post('/items', [GadgetController::class, 'show'])->rules([
            'price' => 'required|numeric|min:1.5|max:10',
            'slot' => 'in:10:30,11:00',
            'at' => 'datetime',
            'size' => 'integer|in:1,2',
            'rate' => 'numeric|in:0.5,1',
        ]);
        $router->post('/photos', static fn(): array => [])->rules(['photo' => 'image|max:512']);

        return new OpenApi()->document($router->routes, 'API', '1');
    }
}
