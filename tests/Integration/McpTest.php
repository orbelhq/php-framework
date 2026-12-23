<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Http\HttpException;
use Orbel\Routing\Route;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ShopTestCase;
use Orbel\Tests\Fixtures\ToolClient;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What an AI agent sees of the routes that are tools, and what its calls do.
 */
final class McpTest extends ShopTestCase
{
    public function testOnlyTheRoutesThatAreToolsAreListed(): void
    {
        $tools = $this->agent()->tools();

        self::assertSame(['get_v2_books', 'post_v2_books', 'get_v2_books_id', 'post_v2_books_id_publish'], [
            ...array_filter(array_keys($tools), static fn(string $name): bool => str_contains($name, 'v2')),
        ]);
        self::assertSame([
            'name' => 'get_v2_books_id',
            'title' => 'Show a book',
            'description' => 'Show a book',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['id' => ['type' => 'integer', 'minimum' => 0]],
                'required' => ['id'],
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
        ], $tools['get_v2_books_id'] ?? null);
    }

    public function testAToolTakesTheFieldsAndThePageOfItsRoute(): void
    {
        $tools = $this->agent()->tools();
        $required = self::at($tools, 'post_v2_books', 'inputSchema', 'required');
        $fields = self::at($tools, 'get_v2_books', 'inputSchema', 'properties');

        self::assertSame(['isbn', 'title', 'price'], $required);
        self::assertSame(['status', 'sort', 'page', 'per_page'], array_keys((array) $fields));
        self::assertSame(
            ['readOnlyHint' => false, 'destructiveHint' => true],
            self::at($tools, 'post_v2_books', 'annotations'),
        );
    }

    public function testAToolSaysTheFormOfAKey(): void
    {
        $route = Route::get('/books/{key:uuid}', static fn(string $key): array => [$key]);
        $tools = new ToolClient(Api::of([$route->mcp()]))->tools();

        self::assertSame(
            ['type' => 'object', 'properties' => ['key' => ['type' => 'string', 'format' => 'uuid']]]
                + ['required' => ['key']],
            $tools['get_books_key']['inputSchema'] ?? null,
        );
    }

    public function testTheDescriptionFollowsTheSummaryAfterABlankLine(): void
    {
        $route = Route::get('/books', static fn(): array => [])->summary('Find books')->description('By title.');
        $tools = new ToolClient(Api::of([$route->mcp()]))->tools();

        self::assertSame("Find books\n\nBy title.", $tools['get_books']['description'] ?? null);
    }

    public function testACallRunsTheRouteAndReturnsItsResponse(): void
    {
        $agent = $this->agent();
        $created = $agent->call('post_v2_books', self::BOOK);
        $shown = $agent->call('get_v2_books_id', ['id' => 1]);

        self::assertSame(['data' => self::STORED], $created['structuredContent'] ?? null);
        self::assertSame([
            'content' => [['type' => 'text', 'text' => json_encode(['data' => self::STORED], JSON_THROW_ON_ERROR)]],
            'isError' => false,
            'structuredContent' => ['data' => self::STORED],
        ], $shown);
    }

    public function testARefusalOfTheRouteIsAToolError(): void
    {
        $agent = $this->agent();
        $agent->call('post_v2_books', self::BOOK);
        $agent->call('post_v2_books_id_publish', ['id' => 1]);
        $invalid = $agent->call('post_v2_books', ['title' => ''] + self::BOOK);
        $refused = $agent->call('post_v2_books_id_publish', ['id' => 1]);

        self::assertSame([true, 422], [$invalid['isError'], $invalid['structuredContent']['status'] ?? null]);
        self::assertSame([true, 409], [$refused['isError'], $refused['structuredContent']['status'] ?? null]);
        self::assertSame('The book is already published.', $refused['structuredContent']['detail'] ?? null);
    }

    public function testARouteThatIsNoToolIsUnknown(): void
    {
        $this->agent()->send('tools/call', ['name' => 'delete_v2_books_id', 'arguments' => ['id' => 1]])
            ->assertJsonPath('error', ['code' => -32602, 'message' => 'Unknown tool']);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[TestWith([[]])]
    #[TestWith([['id' => 'abc']])]
    #[TestWith([['id' => '']])]
    #[TestWith([['id' => null]])]
    #[TestWith([['id' => false]])]
    #[TestWith([['id' => [1]]])]
    public function testACallNeedsTheParametersOfItsPath(array $arguments): void
    {
        $wrong = [['type' => 'text', 'text' => 'The argument "id" is missing or wrong.']];

        self::assertSame(
            ['content' => $wrong, 'isError' => true],
            $this->agent()->call('get_v2_books_id', $arguments),
        );
    }

    public function testTheArgumentsReachTheRouteAsARequestWritesThem(): void
    {
        $echo = self::echo(...);
        $agent = new ToolClient(Api::of([
            Route::get('/books', $echo)->mcp(),
            Route::patch('/books/{slug}', $echo)->mcp(),
            Route::post('/books/{slug}/read', $echo)->mcp(),
        ]));

        self::assertSame(
            ['path' => '/books', 'query' => ['title' => 'Dune', 'page' => '2', 'new' => 'true'], 'body' => ''],
            self::received($agent->call('get_books', ['title' => 'Dune', 'page' => 2, 'new' => true])),
        );
        self::assertSame(
            ['path' => '/books/a%20lamp', 'query' => [], 'body' => '{"title":"Dune"}'],
            self::received($agent->call('patch_books_slug', ['slug' => 'a lamp', 'title' => 'Dune'])),
        );
        self::assertSame(
            ['path' => '/books/7/read', 'query' => [], 'body' => ''],
            self::received($agent->call('post_books_slug_read', ['slug' => 7])),
        );
    }

    /**
     * What a route received, once it answered the call.
     */
    private static function echo(ServerRequestInterface $request): mixed
    {
        return [
            'path' => $request->getUri()->getPath(),
            'query' => $request->getQueryParams(),
            'body' => (string) $request->getBody(),
        ];
    }

    /**
     * @param array{structuredContent?: array<mixed>, ...<string, mixed>} $result
     */
    private static function received(array $result): mixed
    {
        return $result['structuredContent']['data'] ?? null;
    }

    public function testAnErrorOfTheClientIsAToolError(): void
    {
        $cover = Route::get('/cover', static fn(): never => throw new HttpException(400, 'No cover.'));
        $result = new ToolClient(Api::of([$cover->mcp()]))->call('get_cover');

        self::assertSame([true, 'No cover.'], [$result['isError'], $result['structuredContent']['detail'] ?? null]);
    }

    private static function at(mixed $value, string ...$keys): mixed
    {
        return array_reduce(
            $keys,
            static fn(mixed $held, string $key): mixed => is_array($held) ? $held[$key] ?? null : null,
            $value,
        );
    }

    private function agent(): ToolClient
    {
        return new ToolClient($this->app());
    }
}
