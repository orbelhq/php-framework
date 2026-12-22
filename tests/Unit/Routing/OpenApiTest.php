<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use DateTimeImmutable;
use Orbel\Http\Page;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\RequireSession;
use Orbel\Session\Sessions;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\CountingCache;
use Orbel\Tests\Fixtures\JsonPath;
use Orbel\Tests\Fixtures\UserController;
use PHPUnit\Framework\TestCase;

final class OpenApiTest extends TestCase
{
    private const array PAGE_PARAMETERS = [
        ['name' => 'page', 'in' => 'query', 'required' => false, 'schema' => [
            'type' => 'integer', 'minimum' => 1, 'default' => 1,
        ]],
        ['name' => 'per_page', 'in' => 'query', 'required' => false, 'schema' => [
            'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20,
        ]],
    ];

    public function testItDescribesTheApiAndItsPaths(): void
    {
        $document = self::document();
        $paths = JsonPath::at($document, 'paths');

        self::assertSame('3.1.0', $document['openapi']);
        self::assertSame(['title' => 'Shop API', 'version' => '1.0.0'], $document['info']);
        self::assertIsArray($paths);
        self::assertSame(['/v1/users', '/v1/users/{id}'], array_keys($paths));
        self::assertSame(['get', 'post'], array_keys((array) JsonPath::at($paths, '/v1/users')));
    }

    public function testAQueryRuleBecomesAQueryParameter(): void
    {
        self::assertSame([
            'parameters' => [
                [
                    'name' => 'role',
                    'in' => 'query',
                    'required' => false,
                    'schema' => ['type' => ['string', 'null'], 'enum' => ['admin', 'member', null]],
                ],
            ],
            'responses' => [
                '200' => ['description' => 'Success, in the data envelope'],
                '422' => ['$ref' => '#/components/responses/Problem'],
                'default' => ['$ref' => '#/components/responses/Problem'],
            ],
        ], JsonPath::at(self::document(), 'paths./v1/users.get'));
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
        ], JsonPath::at(self::document(), 'paths./v1/users.post'));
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
        ], JsonPath::at(self::document(), 'paths./v1/users/{id}'));
    }

    public function testNullableStringsAcceptNull(): void
    {
        $router = new Router();
        $router->patch('/users/{id:int}', static fn(): array => [])->rules(['name' => 'nullable|string|max:80']);

        $document = new OpenApi()->document($router->routes, 'API', '1');

        $schema = ['type' => 'object', 'properties' => ['name' => ['type' => ['string', 'null'], 'maxLength' => 80]]];

        self::assertStringContainsString(
            json_encode($schema, JSON_THROW_ON_ERROR),
            json_encode($document, JSON_THROW_ON_ERROR),
        );
    }

    public function testItDescribesUntypedFieldsAndTheDescription(): void
    {
        $put = 'paths./gadgets/{id}.put.';
        $document = self::gadgetsDocument();

        self::assertSame(
            ['tags' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 5], 'note' => []],
            JsonPath::at($document, $put . 'requestBody.content.application/json.schema.properties'),
        );
        self::assertSame('Replaces every field.', JsonPath::at($document, $put . 'description'));
        self::assertIsArray(JsonPath::at($document, $put . 'responses.200.content'));
    }

    public function testADeletionAnswersNoContent(): void
    {
        self::assertSame(
            ['description' => 'No content'],
            JsonPath::at(self::gadgetsDocument(), 'paths./gadgets/{id}.delete.responses.204'),
        );
    }

    public function testAHandlerThatReturnsNothingAnswersNoContentWhateverItsMethod(): void
    {
        $router = new Router();
        $router->post('/pings', static function (): void {});
        $router->put('/pings', [GadgetController::class, 'nothing']);
        $router->patch('/pings', static fn(): null => null);
        $document = new OpenApi()->document($router->routes, 'API', '1');
        $operation = ['responses' => [
            '204' => ['description' => 'No content'],
            'default' => ['$ref' => '#/components/responses/Problem'],
        ]];

        self::assertSame(
            ['post' => $operation, 'put' => $operation, 'patch' => $operation],
            JsonPath::at($document, 'paths./pings'),
        );
    }

    public function testAPaginatedListTellsHowToReachEachPage(): void
    {
        $document = self::pagesDocument();

        self::assertSame(self::PAGE_PARAMETERS, JsonPath::at($document, 'paths./tags.get.parameters'));
        self::assertSame(
            [200, 400, 'default'],
            array_keys((array) JsonPath::at($document, 'paths./tags.get.responses')),
        );
    }

    public function testAPaginatedListKeepsItsFiltersBeforeThePage(): void
    {
        self::assertSame(
            ['name', 'page', 'per_page'],
            array_column((array) JsonPath::at(self::pagesDocument(), 'paths./users.get.parameters'), 'name'),
        );
    }

    public function testOneMemberIsNotPaginated(): void
    {
        $document = self::pagesDocument();

        self::assertSame(
            ['id'],
            array_column((array) JsonPath::at($document, 'paths./users/{id}.get.parameters'), 'name'),
        );
        self::assertSame(
            [200, 404, 'default'],
            array_keys((array) JsonPath::at($document, 'paths./users/{id}.get.responses')),
        );
    }

    public function testTheOperationsOfADeprecatedVersionAreDeprecated(): void
    {
        $document = self::versionsDocument();

        self::assertTrue(JsonPath::at($document, 'paths./v1/users.get.deprecated'));
        self::assertNull(JsonPath::at($document, 'paths./v2/users.get.deprecated'));
        self::assertNull(JsonPath::at($document, 'paths./health.get.deprecated'));
    }

    public function testARouteBehindASessionAsksForTheBearerTokenAndAnswers401(): void
    {
        $document = self::sessionsDocument();

        self::assertSame([['bearerAuth' => []]], JsonPath::at($document, 'paths./me.get.security'));
        self::assertSame([['bearerAuth' => []]], JsonPath::at($document, 'paths./notes/{id}.patch.security'));
        self::assertSame(
            [200, 401, 404, 422, 'default'],
            array_keys((array) JsonPath::at($document, 'paths./notes/{id}.patch.responses')),
        );
        self::assertSame('bearer', JsonPath::at($document, 'components.securitySchemes.bearerAuth.scheme'));
        self::assertNull(JsonPath::at($document, 'paths./sign-in.post.security'));
        self::assertNull(JsonPath::at($document, 'paths./sign-in.post.responses.401'));
    }

    public function testAnApiWithoutSessionsHasNoSecurityScheme(): void
    {
        $router = new Router();
        $router->get('/ping', static fn(): array => [])->middleware(AddHeader::class);

        $document = new OpenApi()->document($router->routes, 'API', '1');

        self::assertNull(JsonPath::at($document, 'components.securitySchemes'));
        self::assertNull(JsonPath::at($document, 'paths./ping.get.security'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function gadgetsDocument(): array
    {
        $router = new Router();
        $router->put('/gadgets/{id:int}', [GadgetController::class, 'show'])
            ->description('Replaces every field.')
            ->rules(['tags' => 'required|array|min:1|max:5', 'note' => 'nullable|max:200']);
        $router->delete('/gadgets/{id:int}', [GadgetController::class, 'show']);

        return new OpenApi()->document($router->routes, 'API', '1');
    }

    /**
     * @return array<string, mixed>
     */
    private static function sessionsDocument(): array
    {
        $router = new Router();
        $router->post('/sign-in', static fn(): array => [])->rules(['email' => 'required|email']);
        $router->get('/me', static fn(): array => [])->middleware(AddHeader::class, RequireSession::class);
        $router->patch('/notes/{id:int}', static fn(): array => [])
            ->rules(['text' => 'string'])
            ->middleware(new RequireSession(new Sessions(new CountingCache())));

        return new OpenApi()->document($router->routes, 'API', '1');
    }

    /**
     * @return array<string, mixed>
     */
    private static function pagesDocument(): array
    {
        $router = new Router();
        $router->get('/users', [UserController::class, 'index'])->rules(['name' => 'string']);
        $router->get('/tags', static fn(Page $page): array => []);
        $router->get('/users/{id:int}', [UserController::class, 'show']);

        return new OpenApi()->document($router->routes, 'API', '1');
    }

    /**
     * @return array<string, mixed>
     */
    private static function versionsDocument(): array
    {
        $router = new Router();
        $router->version(1, self::users(...));
        $router->version(2, self::users(...));
        $router->get('/health', static fn(): array => []);
        $versions = new VersionPolicy();
        $versions->deprecate(1, new DateTimeImmutable('2026-12-01'));

        return new OpenApi($versions)->document($router->routes, 'API', '1');
    }

    private static function users(Router $router): void
    {
        $router->get('/users', static fn(): array => []);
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

        return new OpenApi()->document($router->routes, 'Shop API', '1.0.0');
    }
}
