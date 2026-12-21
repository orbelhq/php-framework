<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use DateTimeImmutable;
use Orbel\Http\Page;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Tests\Fixtures\UserController;
use PHPUnit\Framework\TestCase;

final class OpenApiTest extends TestCase
{
    public function testItDescribesTheApiAndItsPaths(): void
    {
        $document = self::document();
        $paths = self::at($document, 'paths');

        self::assertSame('3.1.0', $document['openapi']);
        self::assertSame(['title' => 'Shop API', 'version' => '1.0.0'], $document['info']);
        self::assertIsArray($paths);
        self::assertSame(['/v1/users', '/v1/users/{id}'], array_keys($paths));
        self::assertSame(['get', 'post'], array_keys((array) self::at($paths, '/v1/users')));
    }

    public function testAQueryRuleBecomesAQueryParameter(): void
    {
        self::assertSame([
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
        ], self::at(self::document(), 'paths./v1/users.get'));
    }

    public function testBodyRulesBecomeTheRequestSchema(): void
    {
        self::assertSame([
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
        ], self::at(self::document(), 'paths./v1/users.post'));
    }

    public function testAPathParameterIsRequiredAndTyped(): void
    {
        self::assertSame([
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
        ], self::at(self::document(), 'paths./v1/users/{id}'));
    }

    public function testNullableStringsAcceptNull(): void
    {
        $router = new Router();
        $router->patch('/users/{id:int}', static fn(): array => [])->rules(['name' => 'nullable|string|max:80']);

        $document = new OpenApi('API', '1')->document($router->routes);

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

        $document = new OpenApi('API', '1')->document($router->routes);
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

    public function testAPaginatedListTellsHowToReachEachPage(): void
    {
        $router = new Router();
        $router->get('/users', [UserController::class, 'index'])->rules(['name' => 'string']);
        $router->get('/tags', static fn(Page $page): array => []);
        $router->get('/users/{id:int}', [UserController::class, 'show']);

        $document = new OpenApi('API', '1')->document($router->routes);
        $page = ['name' => 'page', 'in' => 'query', 'required' => false, 'schema' => [
            'type' => 'integer', 'minimum' => 1, 'default' => 1,
        ]];
        $perPage = ['name' => 'per_page', 'in' => 'query', 'required' => false, 'schema' => [
            'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20,
        ]];

        self::assertSame(
            ['name', 'page', 'per_page'],
            array_column((array) self::at($document, 'paths./users.get.parameters'), 'name'),
        );
        self::assertSame([$page, $perPage], self::at($document, 'paths./tags.get.parameters'));
        self::assertSame([200, 400, 'default'], array_keys((array) self::at($document, 'paths./tags.get.responses')));
        self::assertSame(['id'], array_column((array) self::at($document, 'paths./users/{id}.get.parameters'), 'name'));
        self::assertSame(
            [200, 404, 'default'],
            array_keys((array) self::at($document, 'paths./users/{id}.get.responses')),
        );
    }

    public function testTheOperationsOfADeprecatedVersionAreDeprecated(): void
    {
        $router = new Router();
        $users = static function (Router $router): void {
            $router->get('/users', static fn(): array => []);
        };
        $router->version(1, $users);
        $router->version(2, $users);
        $router->get('/health', static fn(): array => []);
        $versions = new VersionPolicy();
        $versions->deprecate(1, new DateTimeImmutable('2026-12-01'));

        $document = new OpenApi('API', '1', $versions)->document($router->routes);

        self::assertTrue(self::at($document, 'paths./v1/users.get.deprecated'));
        self::assertNull(self::at($document, 'paths./v2/users.get.deprecated'));
        self::assertNull(self::at($document, 'paths./health.get.deprecated'));
    }

    private static function at(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private static function document(): array
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->get('/users', static fn(): array => [])->rules(['role' => 'nullable|in:admin,member']);
            $router->get('/users/{id:int}', static fn(): array => [])->summary('Show a user');
            $router->post('/users', static fn(): array => [])->rules(
                ['email' => 'required|email', 'age' => 'integer|min:18', 'site' => 'url'],
            );
        });

        return new OpenApi('Shop API', '1.0.0')->document($router->routes);
    }
}
