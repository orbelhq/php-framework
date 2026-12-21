<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Http\HttpException;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/**
 * How a tool call becomes the request of its route: query for GET, JSON body otherwise.
 */
final class McpRequestTest extends TestCase
{
    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(static fn(Router $router) => $router->version(1, self::v1(...)));
        $this->client = new TestClient($app);
    }

    private static function v1(Router $router): void
    {
        $echo = self::echo(...);
        $router->get('/books', $echo)->summary('Find books')->description('By title.')->mcp();
        $router->patch('/books/{id}', $echo)->summary('Change a book')->mcp();
        $router->post('/books/{id}/read', $echo)->summary('Read a book')->mcp();
        $router->get('/books/{id}/cover', static fn(): never => throw new HttpException(400, 'No cover.'))
            ->summary('Show the cover')->mcp();
    }

    /**
     * What the route received: its query, as parsed and as sent, and its body.
     *
     * @return array{query: array<mixed>, uri: string, body: string}
     */
    private static function echo(ServerRequestInterface $request): array
    {
        return [
            'query' => $request->getQueryParams(),
            'uri' => $request->getUri()->getQuery(),
            'body' => (string) $request->getBody(),
        ];
    }

    public function testTheDescriptionFollowsTheSummaryAfterABlankLine(): void
    {
        $tools = $this->rpc('tools/list');

        self::assertSame("Find books\n\nBy title.", $this->at($tools, 'tools', 0, 'description'));
        self::assertSame('Change a book', $this->at($tools, 'tools', 1, 'description'));
    }

    public function testTheArgumentsOfAGetGoInTheQuery(): void
    {
        self::assertSame(
            ['query' => ['title' => 'Dune', 'page' => 2], 'uri' => 'title=Dune&page=2', 'body' => ''],
            $this->call('get_v1_books', ['title' => 'Dune', 'page' => 2]),
        );
    }

    public function testTheOtherArgumentsGoInTheJsonBody(): void
    {
        self::assertSame(
            ['query' => [], 'uri' => '', 'body' => '{"title":"Dune"}'],
            $this->call('patch_v1_books_id', ['id' => 7, 'title' => 'Dune']),
        );
    }

    public function testACallWithOnlyPathArgumentsSendsNoBody(): void
    {
        self::assertSame(
            ['query' => [], 'uri' => '', 'body' => ''],
            $this->call('post_v1_books_id_read', ['id' => 7]),
        );
    }

    public function testAClientErrorOfTheRouteIsAToolError(): void
    {
        $result = $this->rpc('tools/call', ['name' => 'get_v1_books_id_cover', 'arguments' => ['id' => 7]]);

        self::assertTrue($this->at($result, 'isError'));
        self::assertSame(400, $this->at($result, 'structuredContent', 'status'));
    }

    public function testAFalsePathArgumentIsRefusedLikeAnEmptyOne(): void
    {
        $result = $this->rpc('tools/call', ['name' => 'patch_v1_books_id', 'arguments' => ['id' => false]]);

        self::assertTrue($this->at($result, 'isError'));
        self::assertSame(
            'The argument "id" is required: a string or a number, not empty.',
            $this->at($result, 'content', 0, 'text'),
        );
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function call(string $tool, array $arguments): mixed
    {
        $result = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments]);
        self::assertFalse($this->at($result, 'isError'));

        return $this->at($result, 'structuredContent', 'data');
    }

    /**
     * @param array<string, mixed> $params
     */
    private function rpc(string $method, array $params = []): mixed
    {
        $response = $this->client->post(
            '/mcp',
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
        );
        self::assertSame(200, $response->status());

        return $response->json()['result'] ?? null;
    }

    private function at(mixed $value, string|int ...$keys): mixed
    {
        foreach ($keys as $key) {
            self::assertIsArray($value);
            $value = $value[$key] ?? null;
        }

        return $value;
    }
}
