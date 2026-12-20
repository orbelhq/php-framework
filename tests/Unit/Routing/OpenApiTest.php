<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use PHPUnit\Framework\TestCase;

final class OpenApiTest extends TestCase
{
    public function testItDescribesPathsParametersAndBodies(): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->get('/users', static fn(): array => [])->rules(['role' => 'nullable|in:admin,member']);
            $router->get('/users/{id:int}', static fn(): array => [])->summary('Show a user');
            $router->post('/users', static fn(): array => [])->rules(
                ['email' => 'required|email', 'age' => 'integer|min:18', 'site' => 'url'],
            );
        });

        $document = (new OpenApi('Shop API', '1.0.0'))->document($router->routes());

        self::assertSame('3.1.0', $document['openapi']);
        self::assertSame(['title' => 'Shop API', 'version' => '1.0.0'], $document['info']);
        self::assertSame([
            '/v1/users' => [
                'get' => [
                    'parameters' => [
                        [
                            'name' => 'role',
                            'in' => 'query',
                            'required' => false,
                            'schema' => ['type' => ['string', 'null'], 'enum' => ['admin', 'member']],
                        ],
                    ],
                    'responses' => [
                        '200' => ['description' => 'Success, in the data envelope'],
                        '422' => ['$ref' => '#/components/responses/Problem'],
                        'default' => ['$ref' => '#/components/responses/Problem'],
                    ],
                ],
                'post' => [
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'properties' => [
                            'email' => ['type' => 'string', 'format' => 'email'],
                            'age' => ['type' => 'integer', 'minimum' => 18],
                            'site' => ['type' => 'string', 'format' => 'uri'],
                        ],
                        'required' => ['email'],
                    ]]]],
                    'responses' => [
                        '201' => ['description' => 'Created'],
                        '422' => ['$ref' => '#/components/responses/Problem'],
                        'default' => ['$ref' => '#/components/responses/Problem'],
                    ],
                ],
            ],
            '/v1/users/{id}' => [
                'get' => [
                    'summary' => 'Show a user',
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => [
                        '200' => ['description' => 'Success, in the data envelope'],
                        '404' => ['$ref' => '#/components/responses/Problem'],
                        'default' => ['$ref' => '#/components/responses/Problem'],
                    ],
                ],
            ],
        ], $document['paths']);
    }

    public function testNullableStringsAcceptNull(): void
    {
        $router = new Router();
        $router->patch('/users/{id:int}', static fn(): array => [])->rules(['name' => 'nullable|string|max:80']);

        $document = (new OpenApi('API', '1'))->document($router->routes());

        $schema = ['type' => 'object', 'properties' => ['name' => ['type' => ['string', 'null'], 'maxLength' => 80]]];

        self::assertStringContainsString(
            json_encode($schema, JSON_THROW_ON_ERROR),
            json_encode($document, JSON_THROW_ON_ERROR),
        );
    }

    public function testItDescribesUntypedFieldsDeletionsAndResponseBodies(): void
    {
        $router = new Router();
        $router->put('/gadgets/{id:int}', [GadgetController::class, 'show'])
            ->description('Replaces every field.')
            ->rules(['tags' => 'required|array|min:1|max:5', 'note' => 'nullable|max:200']);
        $router->delete('/gadgets/{id:int}', [GadgetController::class, 'show']);

        $document = (new OpenApi('API', '1'))->document($router->routes());
        $put = 'paths./gadgets/{id}.put.';

        self::assertSame(
            ['tags' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 5], 'note' => []],
            self::at($document, $put . 'requestBody.content.application/json.schema.properties'),
        );
        self::assertSame('Replaces every field.', self::at($document, $put . 'description'));
        self::assertIsArray(self::at($document, $put . 'responses.200.content'));
        self::assertSame(
            ['description' => 'No content'],
            self::at($document, 'paths./gadgets/{id}.delete.responses.204'),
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
