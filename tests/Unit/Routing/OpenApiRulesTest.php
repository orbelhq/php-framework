<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\OpenApi;
use Orbel\Routing\ResponseSchema;
use Orbel\Routing\Router;
use Orbel\Routing\SchemaRules;
use PHPUnit\Framework\TestCase;

final class OpenApiRulesTest extends TestCase
{
    public function testASchemaTurnsBackIntoTheRulesItDescribes(): void
    {
        $schema = [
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
            ],
        ];

        self::assertSame([
            'age' => 'nullable|integer|min:0|max:120',
            'title' => 'required|string|min:2|max:80|in:a,1',
            'tags' => 'array|min:1|max:3',
            'site' => 'url',
            'starts_at' => 'datetime',
            'photo' => 'file',
            'price' => 'numeric|min:1.5',
            'secret' => 'string',
            'odd' => 'string',
        ], SchemaRules::of($schema));
    }

    public function testRulesBecomeTheSchemaOfTheirFields(): void
    {
        $router = new Router();
        $router->post('/items', [GadgetController::class, 'show'])->rules([
            'price' => 'required|numeric|min:1.5|max:10',
            'slot' => 'in:10:30,11:00',
            'at' => 'datetime',
        ]);
        $router->post('/photos', static fn(): array => [])->rules(['photo' => 'image|max:512']);

        $document = new OpenApi('API', '1')->document($router->routes);
        $body = self::at($document, 'paths./items.post.requestBody.content.application/json.schema');

        self::assertSame([
            'type' => 'object',
            'properties' => [
                'price' => ['type' => 'number', 'minimum' => 1.5, 'maximum' => 10],
                'slot' => ['type' => 'string', 'enum' => ['10:30', '11:00']],
                'at' => ['type' => 'string', 'format' => 'date-time'],
            ],
            'required' => ['price'],
        ], $body);
        self::assertSame(
            ['photo' => ['type' => 'string', 'format' => 'binary', 'description' => 'At most 512 KB']],
            self::at($document, 'paths./photos.post.requestBody.content.multipart/form-data.schema.properties'),
        );
        self::assertSame(
            ['application/json' => ['schema' => ResponseSchema::of([GadgetController::class, 'show'])]],
            self::at($document, 'paths./items.post.responses.201.content'),
        );
    }

    public function testEveryErrorPointsToTheProblemComponent(): void
    {
        $document = new OpenApi('API', '1')->document(new Router()->routes);

        $problem = ['$ref' => '#/components/schemas/Problem'];

        $content = 'components.responses.Problem.content.application/problem+json';

        self::assertSame($problem, self::at($document, $content . '.schema'));
        self::assertSame(['type', 'title', 'status'], self::at($document, 'components.schemas.Problem.required'));
        self::assertSame(
            ['type' => 'array', 'items' => ['type' => 'string']],
            self::at($document, 'components.schemas.Problem.properties.errors.additionalProperties'),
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
