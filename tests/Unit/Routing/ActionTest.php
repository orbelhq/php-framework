<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use InvalidArgumentException;
use Orbel\Data\Page;
use Orbel\Http\Created;
use Orbel\Http\Precondition;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Avatars\AvatarParams;
use Orbel\Tests\Fixtures\Greeting;
use Orbel\Tests\Fixtures\Shop\Books\Book;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What stops the start when a handler and its path do not fit.
 */
final class ActionTest extends TestCase
{
    private const string CONTRACT = 'Say what it answers: ->returns(UserResponse::class).';

    private const string QUERY = 'A query is text: an object or a file goes in the body of a POST, a PUT or a PATCH.';

    /**
     * @return array<string, array{Route, string}>
     */
    public static function wrongParameters(): array
    {
        return [
            'a missing parameter' => [
                Route::get('/a', static fn(string $slug): array => [$slug]),
                'The path has no {slug} for the parameter $slug of the handler.',
            ],
            'an integer taken as a text' => [
                Route::get('/a/{id:int}', static fn(string $id): array => [$id]),
                'The path gives {id} as int, and the handler takes it as "string".',
            ],
            'a text taken as an integer' => [
                Route::get('/a/{id}', static fn(int $id): array => [$id]),
                'The path gives {id} as string, and the handler takes it as "int".',
            ],
            'a file in a query' => [
                Route::delete('/a', static fn(AvatarParams $photo): array => [$photo]),
                self::QUERY,
            ],
        ];
    }

    /**
     * @return array<string, array{Route, string}>
     */
    public static function wrongHandlers(): array
    {
        return [
            'a page of nothing' => [Route::get('/a', static fn(Page $page): Page => $page), self::CONTRACT],
            'a creation of nothing' => [Route::post('/a', static fn(Created $one): Created => $one), self::CONTRACT],
            'a model' => [
                Route::get('/a', static fn(Book $book): Book => $book),
                'It answers a model: answer its response, the public contract.',
            ],
            'an unknown method' => [
                Route::get('/a', [Greeting::class, 'none']),
                sprintf('Method %s::none() does not exist', Greeting::class),
            ],
            'a private method' => [
                Route::get('/a', [HiddenController::class, 'show']),
                sprintf('%s::show is not public.', HiddenController::class),
            ],
        ];
    }

    /**
     * @return array<string, array{Route, string}>
     */
    public static function wrongConditions(): array
    {
        $unchecked = 'Only a write whose handler takes a Precondition requires If-Match.';

        return [
            'a condition that nothing checks' => [
                Route::put('/a', static fn(): array => [])->requirePrecondition(),
                $unchecked,
            ],
            'a condition of a read' => [
                Route::get('/a', static fn(Precondition $condition): array => [$condition])->requirePrecondition(),
                $unchecked,
            ],
            'a condition of a tool' => [
                Route::put('/a', static fn(Precondition $condition): array => [$condition])
                    ->requirePrecondition()
                    ->mcp(),
                'An AI agent sends no If-Match: a tool cannot require it.',
            ],
        ];
    }

    /**
     * @return array<string, array{Route, string}>
     */
    public static function wrongKeys(): array
    {
        $useless = 'Only a POST or a PATCH is idempotent(): HTTP says so of the others.';

        return [
            'a key of a read' => [Route::get('/a', static fn(): array => [])->idempotent(), $useless],
            'a key of a replacement' => [Route::put('/a', static fn(): array => [])->idempotent(), $useless],
            'a key of a tool' => [
                Route::post('/a', static fn(): array => [])->idempotent()->mcp(),
                'An AI agent sends no Idempotency-Key: a tool cannot be idempotent().',
            ],
        ];
    }

    #[DataProvider('wrongParameters')]
    #[DataProvider('wrongKeys')]
    #[DataProvider('wrongConditions')]
    #[DataProvider('wrongHandlers')]
    public function testARouteThatCannotWorkStopsTheStart(Route $route, string $reason): void
    {
        $message = sprintf('The route %s %s: %s', $route->method, $route->path, $reason);
        $this->expectExceptionObject(new InvalidArgumentException($message));

        Api::of([$route]);
    }

    public function testAResponseMayHoldAnotherOne(): void
    {
        $route = Route::get('/a', static fn(): NestedResponse => NestedResponse::of((object) [
            'greeting' => Greeting::saying('Hello'),
            'others' => [Greeting::saying('Bye')],
        ]));
        $client = new TestClient(Api::of([$route], ['APP_DEBUG' => 'true']));
        $text = ['type' => 'object', 'required' => ['text'], 'properties' => ['text' => ['type' => 'string']]];

        $client->get('/a')->assertJson([
            'data' => ['greeting' => ['text' => 'Hello'], 'others' => [['text' => 'Bye']]],
        ]);
        $client->get('/openapi.json')->assertJsonPath(
            'paths./a.get.responses.200.content.application/json.schema.properties.data.properties',
            ['greeting' => $text, 'others' => ['type' => 'array', 'items' => $text]],
        );
    }

    public function testAFieldThatTheModelDoesNotHaveIsNeverLeftOut(): void
    {
        $route = Route::get('/a', static fn(): Greeting => Greeting::of((object) ['other' => 1]));

        new TestClient(Api::of([$route], ['APP_DEBUG' => 'true']))->get('/a')
            ->assertStatus(500)
            ->assertJsonPath('detail', Greeting::class . '::$text is never set.');
    }

    public function testARouteTakesALargerBodyWhenItSaysSo(): void
    {
        $body = ['text' => str_repeat('a', 200_000)];
        $client = new TestClient(Api::of([
            Route::post('/small', static fn(TextParams $params): array => [strlen($params->text)]),
            Route::post('/large', static fn(TextParams $params): array => [strlen($params->text)])->maxBody(300_000),
        ]));

        $client->post('/small', $body)->assertStatus(413);
        $client->post('/large', $body)->assertJson(['data' => [200_000]]);
    }
}
