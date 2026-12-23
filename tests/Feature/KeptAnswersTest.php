<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use InvalidArgumentException;
use Nyholm\Psr7\Response;
use Orbel\Http\Accepted;
use Orbel\Routing\Route;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Draft;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The answers that a client uses without asking again, and those that tell it when to ask.
 */
final class KeptAnswersTest extends TestCase
{
    public function testAClientKeepsTheAnswerOfARouteThatSaysSo(): void
    {
        $client = self::api();
        $first = $client->get('/rates')->assertOk()->assertHeader('Cache-Control', 'max-age=3600');

        $client->get('/rates', ['If-None-Match' => $first->header('ETag')])
            ->assertStatus(304)
            ->assertHeader('Cache-Control', 'max-age=3600');
    }

    #[TestWith(['Authorization', 'Bearer one'])]
    #[TestWith(['Cookie', Sessions::COOKIE . '=one'])]
    public function testNoSharedCacheKeepsAPersonalAnswer(string $name, string $value): void
    {
        self::api()->get('/rates', [$name => $value])->assertHeader('Cache-Control', 'private, max-age=3600');
    }

    #[TestWith(['/fails', 'no-cache'])]
    #[TestWith(['/secret', 'no-store'])]
    #[TestWith(['/own', 'max-age=5'])]
    public function testAnErrorASecretAndAChoiceOfTheHandlerAreLeft(string $path, string $expected): void
    {
        self::api()->get($path)->assertHeader('Cache-Control', $expected);
    }

    #[TestWith(['PUT', 60])]
    #[TestWith(['GET', 0])]
    public function testOnlyTheAnswerOfAGetIsKeptForASecondOrMore(string $method, int $seconds): void
    {
        $handler = static fn(): Draft => Draft::number(1);
        $route = $method === 'GET' ? Route::get('/rates', $handler) : Route::put('/rates', $handler);
        $this->expectExceptionObject(
            new InvalidArgumentException('cache() keeps the answer of a GET, for 1 second or more.'),
        );

        $route->cache($seconds);
    }

    public function testAWorkThatEndsLaterSaysWhereAndWhenToAsk(): void
    {
        $client = self::api();

        $client->post('/exports')
            ->assertStatus(202)
            ->assertHeader('Location', '/exports/9')
            ->assertHeader('Retry-After', '5')
            ->assertHeader('ETag', '')
            ->assertJson(['data' => ['id' => 9, 'text' => 'Waiting']]);
        $silent = $client->post('/imports')->assertStatus(202);
        self::assertSame(['', ''], [$silent->header('Location'), $silent->header('Retry-After')]);
    }

    public function testTheDocumentSaysTheWorkAccepted(): void
    {
        $answer = 'paths./exports.post.responses.202.';

        self::api()->get('/openapi.json')
            ->assertJsonPath($answer . 'headers.Location.description', 'The path that tells how the work goes.')
            ->assertJsonPath($answer . 'headers.Retry-After.description', 'The seconds to wait before asking.')
            ->assertJsonPath($answer . 'content.application/json.schema.type', 'object');
    }

    public function testAnAcceptedWorkSaysWhatItHolds(): void
    {
        $this->expectExceptionMessage('Say what it answers: ->returns(UserResponse::class).');

        Api::of([Route::post('/exports', static fn(): Accepted => new Accepted(Draft::number(9)))]);
    }

    private static function api(): TestClient
    {
        $cookie = static fn(): Response => new Response(200, ['Set-Cookie' => 'token=1']);
        $exported = static fn(): Accepted => new Accepted(Draft::number(9, 'Waiting'), '/exports/9', 5);

        return new TestClient(Api::of([
            Route::get('/rates', static fn(): Draft => Draft::number(1))->cache(3600),
            Route::get('/fails', static fn(): never => throw new RuntimeException('Late.'))->cache(60),
            Route::get('/secret', $cookie)->cache(60),
            Route::get('/own', static fn(): Response => new Response(200, ['Cache-Control' => 'max-age=5']))->cache(60),
            Route::post('/exports', $exported)->returns(Draft::class),
            Route::post('/imports', static fn(): Accepted => new Accepted(Draft::number(9)))->returns(Draft::class),
        ], ['APP_DEBUG' => 'true']));
    }
}
