<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Http\Created;
use Orbel\Http\Precondition;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Draft;
use Orbel\Tests\Fixtures\Greeting;
use Orbel\Tests\Fixtures\ShopTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The `ETag` that a write answers, and the `If-Match` that it is sent (RFC 9110 §8.8.3, §13.1.1, RFC 6585 §3).
 *
 * @phpstan-type Answer array{headers?: array<string, mixed>}
 */
final class ConditionalWritesTest extends ShopTestCase
{
    public function testARouteThatDoesNotCheckIfMatchRefusesItAndChangesNothing(): void
    {
        $this->createDune();

        $this->post(self::DUNE . '/publish', headers: ['If-Match' => '"stale"'])
            ->assertStatus(412)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('detail', 'This route does not check If-Match: send the request without it.');
        $this->get(self::DUNE, ['If-Match' => '"stale"'])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->post(self::DUNE . '/publish')->assertOk();
    }

    public function testARouteThatDoesNotCheckIfNoneMatchRefusesItToo(): void
    {
        $this->createDune();

        $this->post(self::DUNE . '/publish', headers: ['If-None-Match' => '*'])
            ->assertStatus(412)
            ->assertJsonPath('detail', 'This route does not check If-None-Match: send the request without it.');
        $this->get(self::DUNE)->assertJsonPath('data.status', 'draft');
    }

    public function testAHandlerThatForgetsToCompareIsAFaultOfTheCode(): void
    {
        $client = self::drafts(
            Route::put('/drafts/{id:int}', static fn(int $id, Precondition $condition): Draft => Draft::number($id)),
        );

        $client->put('/drafts/1')->assertOk();
        $client->put('/drafts/1', headers: ['If-Match' => '"3"'])
            ->assertStatus(500)
            ->assertJsonPath('detail', 'The handler takes a Precondition, and never compared the If-Match sent.');
    }

    #[TestWith(['"3"', '3'])]
    #[TestWith(['"3-gzip"', '3'])]
    #[TestWith(['*', 'none'])]
    #[TestWith([null, 'none'])]
    public function testAUseCaseComparesTheVersionItself(?string $given, string $read): void
    {
        self::expecting()->put('/numbers', headers: $given === null ? [] : ['If-Match' => $given])
            ->assertOk()
            ->assertJsonPath('data.text', $read);
    }

    #[TestWith(['"v3"', 412])]
    #[TestWith(['"03"', 412])]
    #[TestWith(['W/"3"', 412])]
    #[TestWith(['', 412])]
    #[TestWith(['"2", "3"', 400])]
    public function testAnIfMatchThatNamesNoNumberIsRefused(string $given, int $status): void
    {
        self::expecting()->put('/numbers', headers: ['If-Match' => $given])->assertStatus($status);
    }

    public function testAVersionMayBeAText(): void
    {
        self::expecting()->put('/texts', headers: ['If-Match' => '"v3"'])->assertJsonPath('data.text', 'v3');
    }

    public function testAnEmptyIfMatchNamesNoVersion(): void
    {
        $this->createDune();

        $this->patch(self::DUNE, ['title' => 'Dune I'], ['If-Match' => ''])->assertStatus(412);
    }

    public function testTheTagOfAWriteIsThatOfTheNextRead(): void
    {
        $created = $this->createDune()->header('ETag');
        self::assertSame($this->get(self::DUNE)->header('ETag'), $created);

        $changed = $this->patch(self::DUNE, ['title' => 'Dune I'], ['If-Match' => $created])->assertOk();
        self::assertSame($this->get(self::DUNE)->header('ETag'), $changed->header('ETag'));

        $this->patch(self::DUNE, ['title' => 'Dune II'], ['If-Match' => $created])->assertStatus(412);
        $this->patch(self::DUNE, ['title' => 'Dune II'], ['If-Match' => $changed->header('ETag')])->assertOk();
    }

    public function testTheAnswerOfAnActionIsNoVersionOfItsPath(): void
    {
        $this->createDune();

        self::assertSame('', $this->post(self::DUNE . '/publish')->header('ETag'));
    }

    #[TestWith(['PUT'])]
    #[TestWith(['PATCH'])]
    public function testAWriteThatShowsAnotherResponseThanTheReadHasNoTag(string $method): void
    {
        $client = self::drafts(
            Route::get('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id)),
            Route::put('/drafts/{id:int}', static fn(int $id): Greeting => Greeting::saying('Kept')),
            Route::patch('/drafts/{id:int}', static fn(int $id): Greeting => Greeting::saying('Kept')),
            Route::put('/unread', static fn(): Draft => Draft::number(1)),
        );

        $answer = $method === 'PUT' ? $client->put('/drafts/1') : $client->patch('/drafts/1');
        self::assertSame(['', ''], [$answer->header('ETag'), $client->put('/unread')->header('ETag')]);
    }

    public function testAResponseNamesItsVersion(): void
    {
        $client = self::drafts(
            Route::get('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id)->etag(3)),
            Route::post('/drafts', static fn(): Created => new Created(Draft::number(7))->etag(1))
                ->returns(Draft::class),
            Route::put('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id)->etag('v4')),
            Route::delete('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id)->etag(5)),
        );

        $client->get('/drafts/7')->assertHeader('ETag', '"3"')->assertJson(['data' => ['id' => 7, 'text' => 'Hello']]);
        self::assertSame(304, $client->get('/drafts/7', ['If-None-Match' => '"3"'])->status());
        $client->post('/drafts')->assertCreated()->assertHeader('ETag', '"1"');
        $client->put('/drafts/7')->assertHeader('ETag', '"v4"');
        $client->delete('/drafts/7')->assertOk()->assertHeader('ETag', '');
    }

    public function testAnActionGivesTheVersionThatItsResponseNames(): void
    {
        $client = self::drafts(
            Route::get('/drafts', static fn(): Draft => Draft::number(1)),
            Route::post('/drafts', static fn(): Draft => Draft::number(1)),
            Route::post('/drafts/{id:int}/send', static function (int $id, Precondition $condition): Draft {
                $condition->version(3);

                return Draft::number($id)->etag(4);
            }),
        );

        $client->post('/drafts/7/send', headers: ['If-Match' => '"3"'])->assertOk()->assertHeader('ETag', '"4"');
        $client->post('/drafts/7/send', headers: ['If-None-Match' => '"4"'])->assertOk();
        $client->post('/drafts')->assertOk()->assertHeader('ETag', '');
    }

    public function testTheTagOfACompressedWriteIsThatOfTheCompressedRead(): void
    {
        $text = str_repeat('Hello ', 400);
        $client = self::drafts(
            Route::get('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id, $text)),
            Route::put('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id, $text)),
        );
        $gzip = ['Accept-Encoding' => 'gzip'];
        $tag = $client->put('/drafts/1', headers: $gzip)->assertHeader('Content-Encoding', 'gzip')->header('ETag');

        self::assertStringEndsWith('-gzip"', $tag);
        self::assertSame($client->get('/drafts/1', $gzip)->header('ETag'), $tag);
    }

    #[TestWith(['"3"', 200])]
    #[TestWith(['"2", "3"', 200])]
    #[TestWith(['"3-gzip"', 200])]
    #[TestWith(['*', 200])]
    #[TestWith(['W/"3"', 412])]
    #[TestWith(['"2"', 412])]
    #[TestWith(['3', 412])]
    public function testAnAggregateIsWrittenOnTheVersionThatTheClientRead(string $given, int $status): void
    {
        self::assertSame($status, self::versioned()->put('/drafts/1', headers: ['If-Match' => $given])->status());
    }

    public function testARouteThatRequiresIfMatchSaysSoWithoutIt(): void
    {
        self::versioned()->put('/drafts/1')
            ->assertStatus(428)
            ->assertJsonPath('title', 'Precondition Required')
            ->assertJsonPath('detail', 'Send If-Match with the ETag that a GET of the resource gives.');
    }

    public function testARouteIsAValueThatItsCopiesDoNotChange(): void
    {
        $route = Route::get('/drafts', static fn(): array => []);
        $copy = $route->requirePrecondition()->header('X-Cost', 'In cents.');

        self::assertSame([true, ['X-Cost' => 'In cents.']], [$copy->needsPrecondition, $copy->headers]);
        self::assertSame([false, []], [$route->needsPrecondition, $route->headers]);
    }

    public function testTheDocumentSaysTheConditionsAndTheHeadersOfARoute(): void
    {
        $operation = self::versioned()->get('/openapi.json')->assertOk();

        $operation->assertJsonPath('paths./drafts/{id}.put.parameters.1.name', 'If-Match');
        $operation->assertJsonPath('paths./drafts/{id}.put.parameters.1.in', 'header');
        $operation->assertJsonPath('paths./drafts/{id}.put.parameters.1.required', true);
        $operation->assertJsonPath('paths./drafts/{id}.put.responses.412.$ref', '#/components/responses/Problem');
        $operation->assertJsonPath('paths./drafts/{id}.put.responses.428.$ref', '#/components/responses/Problem');
        $operation->assertJsonPath('paths./drafts/{id}.put.responses.200.headers.X-Cost', [
            'description' => 'What the change cost, in cents.',
            'schema' => ['type' => 'string'],
        ]);
    }

    public function testTheDocumentSaysWhichAnswersHaveATag(): void
    {
        self::assertSame(['ETag', 'X-Cost'], $this->headers('/drafts/{id}', 'put', 200));
        self::assertSame(['ETag'], $this->headers('/drafts/{id}', 'get', 200));
        self::assertSame(['ETag', 'Location'], $this->headers('/drafts', 'post', 201));
        self::assertSame([], $this->headers('/drafts/{id}/send', 'post', 200));
        self::assertSame(['ETag'], $this->headers('/drafts/{id}/close', 'post', 200));
        self::assertSame([], $this->headers('/drafts/{id}/close', 'delete', 200));
        self::assertSame([], $this->headers('/drafts/{id}', 'delete', 204));
    }

    /**
     * @return list<string>
     */
    private function headers(string $path, string $method, int $status): array
    {
        /** @var array{paths: array<string, array<string, array{responses: array<int, Answer>}>>} $document */
        $document = self::versioned()->get('/openapi.json')->json();

        return array_keys($document['paths'][$path][$method]['responses'][$status]['headers'] ?? []);
    }

    private static function expecting(): TestClient
    {
        $shown = static fn(int|string|null $version): Draft => Draft::number(1, (string) ($version ?? 'none'));

        return self::drafts(
            Route::put('/numbers', static fn(Precondition $condition): Draft => $shown($condition->expectedInt())),
            Route::put('/texts', static fn(Precondition $condition): Draft => $shown($condition->expectedString())),
        );
    }

    private static function versioned(): TestClient
    {
        $change = static function (int $id, Precondition $condition): Draft {
            $condition->version(3);

            return Draft::number($id)->etag(4);
        };

        return self::drafts(
            Route::get('/drafts/{id:int}', static fn(int $id): Draft => Draft::number($id)->etag(3)),
            Route::put('/drafts/{id:int}', $change)
                ->requirePrecondition()
                ->header('X-Cost', 'What the change cost, in cents.'),
            Route::post('/drafts', static fn(): Created => new Created(Draft::number(7)))->returns(Draft::class),
            Route::post('/drafts/{id:int}/send', static fn(int $id): Draft => Draft::number($id)),
            Route::post('/drafts/{id:int}/close', $change)->requirePrecondition(),
            Route::delete('/drafts/{id:int}/close', $change)->requirePrecondition(),
            Route::delete('/drafts/{id:int}', static function (int $id): void {}),
        );
    }

    private static function drafts(Route ...$routes): TestClient
    {
        return new TestClient(Api::of(array_values($routes), ['APP_DEBUG' => 'true']));
    }
}
