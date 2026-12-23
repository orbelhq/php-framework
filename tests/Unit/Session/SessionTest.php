<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Cache\Cache;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Routing\Route;
use Orbel\Session\Session;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CountingCache;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\SimpleCache\CacheInterface;

final class SessionTest extends TestCase
{
    private string $directory;

    private Cache $cache;

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-sessions-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
        $app = Api::of(self::routes());
        $app->container->instance(CacheInterface::class, $this->cache);
        $this->client = new TestClient($app);
    }

    /**
     * @return list<Route>
     */
    private static function routes(): array
    {
        return [
            Route::post('/sessions', static fn(Sessions $sessions): ResponseInterface => Json::ok(
                ['token' => $sessions->start(['user_id' => 7])->token],
            )),
            Route::get('/me', static fn(Session $session): array => ['user_id' => $session->int('user_id')])
                ->requireSession(),
            Route::delete('/sessions', static fn(Session $own, Sessions $sessions): null => $sessions->end($own))
                ->requireSession(),
        ];
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testATokenOpensTheSessionUntilItEnds(): void
    {
        $created = $this->client->post('/sessions')->json()['data'] ?? null;
        self::assertIsArray($created);
        $token = $created['token'] ?? null;
        self::assertIsString($token);
        $headers = ['Authorization' => 'Bearer ' . $token];

        self::assertSame(['data' => ['user_id' => 7]], $this->client->get('/me', $headers)->json());
        self::assertSame(204, $this->client->delete('/sessions', $headers)->status());
        self::assertSame(401, $this->client->get('/me', $headers)->status());
    }

    public function testAValueIsReadWithItsType(): void
    {
        $session = new Session('token', ['user_id' => 7, 'role' => 'admin']);

        self::assertSame(7, $session->int('user_id'));
        self::assertSame('admin', $session->string('role'));
    }

    #[TestWith(['role'])]
    #[TestWith(['nothing'])]
    public function testASessionWithoutTheIntegerThatARouteNeedsIsRefused(string $name): void
    {
        $this->expectExceptionObject(Sessions::invalidToken());

        new Session('token', ['user_id' => 7, 'role' => 'admin'])->int($name);
    }

    #[TestWith(['user_id'])]
    #[TestWith(['nothing'])]
    public function testASessionWithoutTheTextThatARouteNeedsIsRefused(string $name): void
    {
        $this->expectExceptionObject(Sessions::invalidToken());

        new Session('token', ['user_id' => 7, 'role' => 'admin'])->string($name);
    }

    public function testTheSchemeIsCaseInsensitiveAndStartsTheHeader(): void
    {
        $created = $this->client->post('/sessions')->json()['data'] ?? null;
        self::assertIsArray($created);
        $token = $created['token'] ?? null;
        self::assertIsString($token);

        self::assertSame(200, $this->client->get('/me', ['Authorization' => 'bearer ' . $token])->status());
        self::assertSame(401, $this->client->get('/me', ['Authorization' => 'Basic Bearer ' . $token])->status());
    }

    public function testRequestsWithoutAValidTokenGet401(): void
    {
        $missing = $this->client->get('/me');
        $invalid = $this->client->get('/me', ['Authorization' => 'Bearer nope']);

        self::assertSame(401, $missing->status());
        self::assertSame('Bearer', $missing->header('WWW-Authenticate'));
        self::assertSame('The token is invalid or expired.', $invalid->json()['detail'] ?? null);
        $challenge = 'Bearer error="invalid_token", error_description="The token is invalid or expired."';
        self::assertSame($challenge, $invalid->header('WWW-Authenticate'));
        self::assertSame('no-store', $invalid->header('Cache-Control'));
    }

    public function testASignedInResponseIsPrivate(): void
    {
        $created = $this->client->post('/sessions')->json()['data'] ?? null;
        self::assertIsArray($created);
        $token = $created['token'] ?? null;
        self::assertIsString($token);

        $response = $this->client->get('/me', ['Authorization' => 'Bearer ' . $token]);

        self::assertSame('private, no-cache', $response->header('Cache-Control'));
    }

    public function testOnlyAHashOfTheTokenIsStored(): void
    {
        $session = new Sessions($this->cache)->start(['user_id' => 7]);

        self::assertFalse($this->cache->has($session->token));
        self::assertTrue($this->cache->has('session.' . hash('sha256', $session->token)));
    }

    public function testRotationGivesANewTokenAndEndsTheOldOne(): void
    {
        $sessions = new Sessions($this->cache);
        $old = $sessions->start(['user_id' => 7]);
        $new = $sessions->rotate($old);

        self::assertNotSame($old->token, $new->token);
        self::assertNull($sessions->find($old->token));
        self::assertSame(['user_id' => 7], $sessions->find($new->token)?->values);
    }

    public function testASessionTheCacheCannotStoreIsRefused(): void
    {
        $cache = new CountingCache();
        $cache->refusesWrites = true;

        $this->expectExceptionObject(new HttpException(500, 'The session could not be stored.'));

        new Sessions($cache)->start(['user_id' => 7]);
    }

    public function testAFailedRotationKeepsTheOldSession(): void
    {
        $cache = new CountingCache();
        $sessions = new Sessions($cache);
        $old = $sessions->start(['user_id' => 7]);
        $cache->refusesWrites = true;

        self::assertSame('The session could not be stored.', self::rotationError($sessions, $old));
        self::assertSame(['user_id' => 7], $sessions->find($old->token)?->values);
    }

    public function testASessionTheCacheCannotDeleteIsReported(): void
    {
        $cache = new CountingCache();
        $sessions = new Sessions($cache);
        $session = $sessions->start(['user_id' => 7]);
        $cache->refusesDeletes = true;

        $this->expectExceptionObject(new HttpException(500, 'The session could not be ended.'));

        $sessions->end($session);
    }

    public function testARotationThatCannotEndTheOldSessionIsReportedAndKeepsIt(): void
    {
        $cache = new CountingCache();
        $sessions = new Sessions($cache);
        $old = $sessions->start(['user_id' => 7]);
        $cache->refusesDeletes = true;

        self::assertSame('The session could not be ended.', self::rotationError($sessions, $old));
        self::assertSame(['user_id' => 7], $sessions->find($old->token)?->values);
    }

    private static function rotationError(Sessions $sessions, Session $session): string
    {
        try {
            $sessions->rotate($session);
        } catch (HttpException $error) {
            return $error->getMessage();
        }

        return 'The rotation succeeded.';
    }
}
