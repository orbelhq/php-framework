<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use InvalidArgumentException;
use Orbel\Cache\Cache;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Orbel\Foundation\Wiring;
use Orbel\Http\Actor;
use Orbel\Routing\Route;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Greeting;
use Orbel\Tests\Fixtures\IdempotentNotes;
use Override;
use PDOException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What `->idempotent()` changes for a route: its guards, its document and the prune of its keys.
 */
final class IdempotentRoutesTest extends TestCase
{
    private const string MISSING = 'An idempotent() route needs the table idempotency_keys: run orbel make migration '
        . 'idempotency, then orbel migrate.';

    private Database $database;

    private Application $app;

    #[Override]
    protected function setUp(): void
    {
        $this->database = Database::open('sqlite::memory:', '');
        $this->database->runScript('CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT)');
        $this->database->runScript(IdempotentNotes::TABLE);
        $this->app = IdempotentNotes::on($this->database, settings: [
            'IDEMPOTENCY_LIFETIME' => '5',
            'CACHE_PATH' => sys_get_temp_dir() . '/orbel-idempotent-' . getmypid(),
        ]);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->app->container->make(Cache::class)->clear();
    }

    public function testARouteWithoutTheKeySaysSo(): void
    {
        new TestClient($this->app)->post('/notes')
            ->assertStatus(400)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    /**
     * The guard is written after the word: the answer that was kept is still given only to its client.
     */
    public function testARequestIsSignedInBeforeItGetsAKeptAnswer(): void
    {
        $this->app->routes([
            Route::post('/me', static fn(ServerRequestInterface $request): Greeting => Greeting::saying(
                self::actor($request) . bin2hex(random_bytes(4)),
            ))->idempotent()->requireSession(),
        ]);
        $sessions = $this->app->container->make(Sessions::class);
        $client = new TestClient($this->app);
        $as = static fn(string $token): array => ['Idempotency-Key' => 'k', 'Authorization' => 'Bearer ' . $token];
        $first = $client->post('/me', headers: $as($sessions->start('7', [])->token))->assertOk()->json();

        self::assertStringContainsString('"7', json_encode($first, JSON_THROW_ON_ERROR));
        self::assertSame($first, $client->post('/me', headers: $as($sessions->start('7', [])->token))->json());
        self::assertNotSame($first, $client->post('/me', headers: $as($sessions->start('8', [])->token))->json());
        $client->post('/me', headers: $as('wrong'))->assertStatus(401);
    }

    public function testTheDocumentSaysTheKeyAndItsProblems(): void
    {
        $document = new TestClient($this->app)->get('/openapi.json')->assertOk();

        $document->assertJsonPath('paths./notes.post.parameters.0.name', 'Idempotency-Key');
        $document->assertJsonPath('paths./notes.post.parameters.0.required', true);

        $document->assertJsonPath('paths./notes.post.responses.201.headers.Idempotent-Replayed.description', (
            'true when the answer is the one that the key already got.'
        ));

        foreach ([400, 409, 422] as $status) {
            $problem = sprintf('paths./notes.post.responses.%d.$ref', $status);
            $document->assertJsonPath($problem, '#/components/responses/Problem');
        }
    }

    public function testThePruneDeletesTheExpiredKeysOnly(): void
    {
        $client = new TestClient($this->app);
        $client->post('/notes', headers: ['Idempotency-Key' => 'old']);
        $this->database->run('UPDATE idempotency_keys SET expires_at = expires_at - 5');
        $client->post('/notes', headers: ['Idempotency-Key' => 'new']);

        self::assertTrue(new Wiring($this->app)->pruner()->prune());
        self::assertCount(1, $this->database->select('SELECT id FROM idempotency_keys'));
    }

    public function testAKeyThatWouldNotLastStopsTheStart(): void
    {
        Api::with(['IDEMPOTENCY_LIFETIME' => '1']);
        $this->expectExceptionObject(new InvalidArgumentException('IDEMPOTENCY_LIFETIME must be 1 or more, not 0.'));

        Api::with(['IDEMPOTENCY_LIFETIME' => '0']);
    }

    public function testAnApiWithoutSuchARouteNeedsNoTable(): void
    {
        $app = Api::with(['CACHE_PATH' => sys_get_temp_dir() . '/orbel-idempotent-none']);

        self::assertTrue(new Wiring($app)->pruner()->prune());
    }

    /**
     * PHP-FPM has no start of its own: the instance is not ready, so a load balancer sends it nothing.
     */
    public function testAnApiWithoutTheTableOfItsKeysIsNotReady(): void
    {
        $client = new TestClient($this->app);
        $client->get('/ready')->assertOk();
        $this->database->runScript('DROP TABLE idempotency_keys');

        $client->get('/ready')->assertStatus(500)->assertJsonPath('detail', self::MISSING);
        new TestClient(Api::with())->get('/ready')->assertOk();
    }

    /**
     * A database that is down is not a table that is missing: the worker starts, and answers once it is back.
     */
    public function testOnlyAMissingTableIsAMistakeOfTheProject(): void
    {
        $this->database->runScript('ALTER TABLE idempotency_keys RENAME COLUMN expires_at TO ends_at');

        $this->expectException(PDOException::class);

        new Wiring($this->app)->keys()?->check();
    }

    private static function actor(ServerRequestInterface $request): string
    {
        $actor = $request->getAttribute(Actor::class);

        return $actor instanceof Actor ? $actor->id : 'none';
    }
}
