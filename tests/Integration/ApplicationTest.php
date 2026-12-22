<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use DateTimeImmutable;
use Nyholm\Psr7\ServerRequest;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\UserController;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ApplicationTest extends TestCase
{
    private Application $app;

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $app = new Application(new Container(), debug: false);
        $app->routes(static fn(Router $router) => $router->version(1, self::v1(...)));
        $app->versions->deprecate(
            1,
            new DateTimeImmutable('2027-01-01T00:00:00Z'),
            new DateTimeImmutable('2027-07-01T00:00:00Z'),
        );

        $this->app = $app;
        $this->client = new TestClient($app);
    }

    private static function v1(Router $router): void
    {
        $router->get('/users', [UserController::class, 'index']);
        $router->get('/users/{id:int}', [UserController::class, 'show'])->summary('Show a user');
        $router->post('/users', [UserController::class, 'store'])->rules(['name' => 'required|string|max:80']);
        $router->delete('/users/{id:int}', [UserController::class, 'destroy']);
        $router->post('/notes', static fn(): array => ['id' => 1])->maxBody(200_000);
        $router->get('/ping', static fn(): array => ['pong' => true])->middleware(AddHeader::class);
        $router->get('/boom', static fn(): never => throw new RuntimeException('secret'));
    }

    public function testHealthAnswersOkWithoutARoute(): void
    {
        $response = $this->client->get('/health');

        self::assertSame(200, $response->status());
        self::assertSame(['data' => ['status' => 'ok']], $response->json());
        self::assertSame('no-store', $response->header('Cache-Control'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertSame(200, $this->client->request('HEAD', '/health')->status());
        self::assertSame(404, $this->client->post('/health')->status());
    }

    public function testItReturnsAResourceInTheEnvelope(): void
    {
        $response = $this->client->get('/v1/users/1');

        self::assertSame(200, $response->status());
        self::assertSame(['data' => ['id' => 1, 'name' => 'Ada']], $response->json());
        self::assertSame('application/json', $response->header('Content-Type'));
    }

    public function testItRendersHttpErrorsAsProblemDetails(): void
    {
        $response = $this->client->get('/v1/users/9');

        self::assertSame(404, $response->status());
        self::assertSame('application/problem+json', $response->header('Content-Type'));
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404, 'detail' => 'User 9 does not exist.'],
            $response->json(),
        );
    }

    public function testItValidatesTheBodyAndReturns422(): void
    {
        $response = $this->client->post('/v1/users', ['name' => '']);

        self::assertSame(422, $response->status());
        self::assertSame(['name' => ['The name field is required.']], $response->json()['errors']);
    }

    public function testItCreatesWith201(): void
    {
        $response = $this->client->post('/v1/users', ['name' => 'Linus', 'admin' => true]);

        self::assertSame(201, $response->status());
        self::assertSame(['data' => ['id' => 3, 'name' => 'Linus']], $response->json());
        self::assertSame('/v1/users/3', $response->header('Location'));
    }

    public function testTheLocationOfACreatedUserIgnoresATrailingSlash(): void
    {
        self::assertSame('/v1/users/3', $this->client->post('/v1/users/', ['name' => 'Linus'])->header('Location'));
    }

    public function testABodyOfWhitespaceIsAnEmptyInput(): void
    {
        $request = new ServerRequest('POST', '/v1/users', ['Content-Type' => 'application/json'], " \n ");

        self::assertSame(422, $this->app->handle($request)->getStatusCode());
    }

    public function testHeadAnswersLikeGetWithoutABody(): void
    {
        $response = $this->client->request('HEAD', '/v1/users/1');

        self::assertSame(200, $response->status());
        self::assertSame('application/json', $response->header('Content-Type'));
        self::assertSame('', (string) $response->response->getBody());
    }

    public function testOptionsListsTheAllowedMethods(): void
    {
        $response = $this->client->request('OPTIONS', '/v1/users/1');

        self::assertSame(204, $response->status());
        self::assertSame('GET, HEAD, DELETE, OPTIONS', $response->header('Allow'));
        self::assertSame(404, $this->client->request('OPTIONS', '/v1/missing')->status());
    }

    public function testItReturns204WhenTheControllerReturnsNull(): void
    {
        self::assertSame(204, $this->client->delete('/v1/users/1')->status());
    }

    public function testItRejectsANonJsonBody(): void
    {
        $raw = $this->client->request('POST', '/v1/users', ['name' => 'x'], ['Content-Type' => 'text/plain']);

        self::assertSame([415, 'Send the body as application/json.'], [$raw->status(), $raw->json()['detail'] ?? null]);
    }

    public function testADeclaredTypeThatIsNotJsonIsRefusedEvenWithoutABody(): void
    {
        // A form of another site always declares its type, and needs no CORS preflight.
        $empty = $this->client->request('POST', '/v1/users', null, ['Content-Type' => 'text/plain']);
        $untyped = new TestResponse($this->app->handle(new ServerRequest('POST', '/v1/users', [], '{"name":"x"}')));

        $json = 'Send the body as application/json.';
        self::assertSame([415, $json], [$empty->status(), $empty->json()['detail'] ?? null]);
        self::assertSame(415, $untyped->status());
        self::assertSame(422, $this->client->request('POST', '/v1/users')->status());
        self::assertSame(204, $this->client->delete('/v1/users/1', ['Content-Type' => 'application/json'])->status());
    }

    #[TestWith(['{"name":', 'The request body is not valid JSON.'])]
    #[TestWith(['"Ada"', 'The request body must be a JSON object.'])]
    #[TestWith(['[1, 2]', 'The request body must be a JSON object.'])]
    #[TestWith(['[]', 'The request body must be a JSON object.'])]
    #[TestWith([" \n[]", 'The request body must be a JSON object.'])]
    public function testABodyThatIsNotAJsonObjectIsA400(string $body, string $detail): void
    {
        $response = $this->send($body);

        self::assertSame([400, $detail], [$response->status(), $response->json()['detail'] ?? null]);
    }

    public function testBlanksBeforeAJsonObjectAreNoError(): void
    {
        self::assertSame(422, $this->send(" \t\r\n{}")->status());
    }

    /**
     * Sends a raw JSON body, as a client would, to the creation of a user.
     */
    private function send(string $body): TestResponse
    {
        return new TestResponse($this->app->handle(
            new ServerRequest('POST', '/v1/users', ['Content-Type' => 'application/json'], $body),
        ));
    }

    public function testOnlyAJsonMediaTypeIsReadAsJson(): void
    {
        $send = fn(string $type): int => $this->client
            ->request('POST', '/v1/users', ['name' => 'x'], ['Content-Type' => $type])->status();

        // A web page of another site can send text/plain without a CORS preflight.
        self::assertSame(415, $send('text/plain; json'));
        self::assertSame(415, $send('text/json'));
        self::assertSame(201, $send('application/json; charset=utf-8'));
        self::assertSame(201, $send('application/vnd.api+json'));
    }

    public function testAFormIsRefusedOnARouteWithoutAFile(): void
    {
        // A web page of another site can post a form without a CORS preflight.
        $type = ['Content-Type' => 'multipart/form-data; boundary=x'];

        $response = $this->client->request('POST', '/v1/users', null, $type);

        $json = 'Send the body as application/json.';
        self::assertSame([415, $json], [$response->status(), $response->json()['detail'] ?? null]);
    }

    public function testABodyAbove128KiBIsRefusedUnlessTheRouteTakesMore(): void
    {
        $body = ['name' => str_repeat('a', 131_072)];
        self::assertSame('Content Too Large', $this->client->post('/v1/users', $body)->json()['title']);
        self::assertSame(201, $this->client->post('/v1/notes', $body)->status());
        self::assertSame(413, $this->client->post('/v1/notes', ['name' => str_repeat('a', 200_000)])->status());
    }

    public function testItResolvesTheVersionFromTheAcceptVersionHeader(): void
    {
        self::assertSame(200, $this->client->get('/users/2', ['Accept-Version' => '1'])->status());
    }

    public function testItAnnouncesDeprecatedVersions(): void
    {
        $response = $this->client->get('/v1/users/1');

        self::assertSame('@1798761600', $response->header('Deprecation'));
        self::assertSame('Thu, 01 Jul 2027 00:00:00 GMT', $response->header('Sunset'));
    }

    public function testItAnswers405WithTheAllowHeader(): void
    {
        $response = $this->client->request('PUT', '/v1/users/1');

        self::assertSame(405, $response->status());
        self::assertSame('GET, HEAD, DELETE, OPTIONS', $response->header('Allow'));
    }

    public function testItRunsRouteMiddleware(): void
    {
        self::assertSame('yes', $this->client->get('/v1/ping')->header('X-Orbel-Test'));
    }

    public function testGlobalMiddlewareAlsoSeeErrors(): void
    {
        $app = new Application(new Container());
        $app->middleware(AddHeader::class);

        self::assertSame('yes', new TestClient($app)->get('/v1/missing')->header('X-Orbel-Test'));
    }

    public function testItHidesInternalErrorsOutsideDebug(): void
    {
        $response = $this->client->get('/v1/boom');

        self::assertSame(500, $response->status());
        self::assertArrayNotHasKey('detail', $response->json());
    }

    public function testItPaginatesAList(): void
    {
        $response = $this->client->get('/v1/users?page=2&per_page=1');

        self::assertSame(200, $response->status());
        self::assertSame([
            'data' => [['id' => 2, 'name' => 'Grace']],
            'meta' => ['page' => 2, 'per_page' => 1, 'total' => 2, 'last_page' => 2],
        ], $response->json());
    }

    public function testItRejectsAPageSizeAboveTheMaximum(): void
    {
        self::assertSame(400, $this->client->get('/v1/users?per_page=101')->status());
    }

    #[TestWith(['GET', '/v1/users?name=A%FFB'])]
    #[TestWith(['GET', '/v1/users?%FF=1'])]
    #[TestWith(['GET', '/v1/users?tags[]=%FF'])]
    #[TestWith(['POST', '/v1/users?src=%FF'])]
    #[TestWith(['DELETE', '/v1/users/1?reason=%FF'])]
    public function testAQueryWhoseTextIsNotUtf8IsABadRequest(string $method, string $uri): void
    {
        $response = $this->client->request($method, $uri, $method === 'POST' ? ['name' => 'Ada'] : null);

        self::assertSame(
            [400, 'Send the query and the fields of a form as UTF-8 text.'],
            [$response->status(), $response->json()['detail'] ?? null],
        );
    }

    public function testAQueryOfUtf8IsRead(): void
    {
        self::assertSame(200, $this->client->get('/v1/users?name=caf%C3%A9')->status());
    }

    public function testItRejectsAPageWhoseOffsetOverflows(): void
    {
        self::assertSame(400, $this->client->get('/v1/users?page=9223372036854775807')->status());
        self::assertSame(400, $this->client->get('/v1/users?page=99999999999999999999')->status());
        self::assertSame(200, $this->client->get('/v1/users?page=92233720368547758&per_page=100')->status());
    }
}
