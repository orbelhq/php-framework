<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use ArrayObject;
use Nyholm\Psr7\ServerRequest;
use Orbel\Data\Page;
use Orbel\Data\PageRequest;
use Orbel\Database\Database;
use Orbel\Http\Created;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\Greeting;
use Orbel\Tests\Fixtures\OptionalLog;
use Orbel\Tests\Fixtures\RecordPaths;
use Orbel\Tests\Fixtures\ServerOnSqlite;
use Orbel\Tests\Fixtures\Shop\Books\BookResponse;
use Orbel\Tests\Fixtures\ShopTestCase;
use PDO;
use PDOException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What the application answers around the routes, and what a handler may take and return.
 */
final class ApplicationTest extends ShopTestCase
{
    public function testHealthAndReadyAnswerWithoutARoute(): void
    {
        foreach (['/health', '/ready', '/health/'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertJson(['data' => ['status' => 'ok']])
                ->assertHeader('Cache-Control', 'no-store')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->client()->send(new ServerRequest('HEAD', $path))->assertOk();
            $this->post($path)->assertStatus(405)->assertHeader('Allow', 'GET, HEAD, OPTIONS');
            $this->client()->send(new ServerRequest('OPTIONS', $path))->assertNoContent();
        }
    }

    public function testAnApiWhoseDatabaseIsAwayIsNotReady(): void
    {
        $app = Api::with();
        $app->container->instance(Database::class, new Database(static fn(): PDO => throw new PDOException('Down')));
        $client = new TestClient($app);

        $client->get('/ready')->assertStatus(503)->assertJsonPath('detail', 'The database does not answer.');
        $client->get('/health')->assertOk();
    }

    public function testAnApiWhoseDatabaseOnlyReadsIsReadyAndSaysSo(): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $logger = new CollectingLogger();
        $app = Api::with();
        $app->container->instance(LoggerInterface::class, $logger);
        $app->container->instance(Database::class, new Database($server));
        $client = new TestClient($app);

        foreach (['off', 'on', 'on', 'off'] as $server->readOnly) {
            $state = $server->readOnly === 'on' ? ['database' => 'read_only'] : [];
            $client->get('/ready')->assertOk()->assertJson(['data' => ['status' => 'ok', ...$state]]);
        }

        self::assertSame(['read_only', 'read_write'], array_column($logger->contexts, 'state'));
        self::assertSame('warning The database is now {state}.', $logger->lines[0] ?? null);
    }

    public function testAnApiIsReadyOnceWhatItsProjectChecksAnswers(): void
    {
        /** @var ArrayObject<int, string> $faults */
        $faults = new ArrayObject(['The queue of ada is down.']);
        $check = static function (LoggerInterface $logger) use ($faults): void {
            foreach ($faults as $fault) {
                $logger->info($fault);

                throw new RuntimeException($fault);
            }
        };
        $client = new TestClient(Api::with()->checks($check));

        $down = $client->get('/ready')->assertStatus(503);
        self::assertSame('What the API needs does not answer.', $down->json()['detail'] ?? null);
        $client->get('/health')->assertOk();

        $faults->exchangeArray([]);
        $client->get('/ready')->assertOk();
    }

    public function testHeadAnswersAsGetWithoutABody(): void
    {
        $this->createDune();
        $response = $this->client()->send(new ServerRequest('HEAD', self::DUNE));

        $response->assertOk()->assertHeader('Content-Type', 'application/json');
        self::assertSame('', (string) $response->response->getBody());
        self::assertSame($this->get(self::DUNE)->header('ETag'), $response->header('ETag'));
    }

    public function testThePathIsKnownBeforeItsMethods(): void
    {
        $methods = 'DELETE, GET, HEAD, OPTIONS, PATCH';

        $this->put(self::DUNE)
            ->assertStatus(405)
            ->assertHeader('Allow', $methods)
            ->assertHeader('Accept-Patch', 'application/json')
            ->assertJsonPath('detail', 'The path does not answer PUT.');
        $this->client()->send(new ServerRequest('OPTIONS', self::DUNE))
            ->assertNoContent()
            ->assertHeader('Accept-Patch', 'application/json')
            ->assertHeader('Allow', $methods);
        $this->client()->send(new ServerRequest('OPTIONS', '/v2/none'))->assertNotFound();
        $this->put('/v2/none')->assertNotFound()->assertJsonPath('detail', 'No route matches "/v2/none".');
    }

    public function testTheMiddlewaresRunFromTheFirstToTheOneOfTheRoute(): void
    {
        [$group, $route] = [new RecordPaths(), new RecordPaths()];
        $app = Api::of([
            Route::group('/admin')->use($group)->routes([
                Route::get('/a', static fn(): array => [])->use($route),
                Route::get('/b', static fn(): array => []),
            ]),
        ])->use(AddHeader::class);
        $client = new TestClient($app);

        $client->get('/admin/a')->assertOk()->assertHeader('X-Orbel-Test', 'yes');
        $client->get('/admin/b')->assertOk();
        $client->get('/none')->assertNotFound()->assertHeader('X-Orbel-Test', 'yes');
        self::assertSame([['/admin/a', '/admin/b'], ['/admin/a']], [$group->paths, $route->paths]);
    }

    public function testAnErrorOfTheCodeIsHiddenOutOfDebug(): void
    {
        $routes = [Route::get('/boom', static fn(): never => throw new RuntimeException('secret'))];
        $hidden = ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500]
            + ['instance' => 'urn:orbel:request:7'];

        new TestClient(Api::of($routes))->get('/boom', ['X-Request-Id' => '7'])->assertStatus(500)->assertJson($hidden);
        new TestClient(Api::of($routes, ['APP_DEBUG' => 'true']))->get('/boom')->assertJsonPath('detail', 'secret');
    }

    public function testAHandlerTakesTheRequestItsPathAndAService(): void
    {
        $show = static fn(string $slug, int $id, OptionalLog $log): array => [$slug, $id, $log->log !== null];
        $method = static fn(ServerRequestInterface $request): array => [$request->getMethod()];
        $client = new TestClient(Api::of([
            Route::get('/shops/{slug}/books/{id:int}', $show),
            Route::delete('/shops', $method),
        ]));

        $client->get('/shops/a%20b/books/7')->assertJson(['data' => ['a b', 7, true]]);
        $client->delete('/shops')->assertJson(['data' => ['DELETE']]);
    }

    public function testAPageOnlyShowsTheResponseOfItsRoute(): void
    {
        $list = static fn(PageRequest $page): Page => new Page([['secret' => 1]], 1, $page);
        $app = Api::of([Route::get('/books', $list)->returns(BookResponse::class)], ['APP_DEBUG' => 'true']);

        new TestClient($app)->get('/books')
            ->assertStatus(500)
            ->assertJsonPath('detail', sprintf('Each row of the page must be a %s.', BookResponse::class));
    }

    public function testACreationSaysWhereItIs(): void
    {
        $create = static fn(): Created => new Created(Greeting::saying('Hello'), 3, '/v1/greetings/9');
        $app = Api::of([Route::post('/visits', $create)->returns(Greeting::class)]);

        new TestClient($app)->post('/visits')->assertCreated()->assertHeader('Location', '/v1/greetings/9');
    }

    public function testACreationWithoutAnIdHasNoLocation(): void
    {
        $create = static fn(): Created => new Created(Greeting::saying('Hello'));
        $app = Api::of([Route::post('/greetings', $create)->returns(Greeting::class)]);
        $response = new TestClient($app)->post('/greetings')->assertCreated();

        self::assertFalse($response->response->hasHeader('Location'));
    }
}
