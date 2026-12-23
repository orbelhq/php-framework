<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Cache\Cache;
use Orbel\Filesystem\Folders;
use Orbel\Http\JsonResponse;
use Orbel\Routing\Route;
use Orbel\Session\CachedSessions;
use Orbel\Session\RequireSession;
use Orbel\Session\Session;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class SessionCookieTest extends TestCase
{
    private string $directory;

    private Cache $cache;

    private Sessions $sessions;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-sessions-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
        $this->sessions = new Sessions(new CachedSessions($this->cache), 3600);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testTheLoginSetsTheCookieAndReturnsTheCsrfToken(): void
    {
        $response = $this->client()->post('/sessions');
        $cookie = $response->header('Set-Cookie');

        self::assertMatchesRegularExpression(
            '/^__Host-orbel_session=[0-9a-f]{64}; Path=\/; Max-Age=3600; HttpOnly; Secure; SameSite=Lax$/',
            $cookie,
        );
        self::assertSame(
            '__Host-orbel_session=; Path=/; Max-Age=0; HttpOnly; Secure; SameSite=Lax',
            $this->sessions->cookie(null),
        );
        self::assertSame('no-store', $response->header('Cache-Control'));
        $session = $response->json()['data'] ?? null;
        self::assertIsArray($session);
        self::assertIsString($session['csrf'] ?? null);
    }

    public function testTheCookieOpensTheSessionAndChangesNeedTheCsrfToken(): void
    {
        $session = $this->sessions->start('7', ['user_id' => 7]);
        $client = $this->client();
        $cookie = ['Cookie' => 'theme=dark; __Host-orbel_session=' . $session->token];

        self::assertSame(['data' => ['user_id' => 7]], $client->get('/me', $cookie)->json());
        self::assertSame(403, $client->delete('/sessions', $cookie)->status());
        self::assertSame(403, $client->delete('/sessions', $cookie + ['X-CSRF-Token' => 'wrong'])->status());
    }

    public function testTheLogoutWithTheCsrfTokenEndsTheSessionAndClearsTheCookie(): void
    {
        $session = $this->sessions->start('7', ['user_id' => 7]);
        $client = $this->client();
        $cookie = ['Cookie' => 'theme=dark; __Host-orbel_session=' . $session->token];
        $logout = $client->delete('/sessions', $cookie + ['X-CSRF-Token' => $session->csrf()]);

        self::assertSame(204, $logout->status());
        self::assertSame($this->sessions->cookie(null), $logout->header('Set-Cookie'));
        self::assertSame(401, $client->get('/me', $cookie)->status());
    }

    public function testAnEmptyCookieIsNoToken(): void
    {
        $response = $this->client()->get('/me', ['Cookie' => Sessions::COOKIE . '=']);

        self::assertSame(401, $response->status());
        self::assertSame('A bearer token is required.', $response->json()['detail'] ?? null);
    }

    public function testTheCookieWithoutItsHostPrefixIsRefused(): void
    {
        $session = $this->sessions->start('7', ['user_id' => 7]);
        $response = $this->client()->get('/me', ['Cookie' => 'orbel_session=' . $session->token]);

        self::assertSame(401, $response->status());
    }

    public function testTheCookieIsIgnoredUnlessEnabled(): void
    {
        $session = $this->sessions->start('7', ['user_id' => 7]);
        $response = $this->client(cookies: false)->get(
            '/me',
            ['Cookie' => Sessions::COOKIE . '=' . $session->token],
        );

        self::assertSame(401, $response->status());
        self::assertSame('A bearer token is required.', $response->json()['detail'] ?? null);
    }

    public function testTheBearerTokenComesBeforeTheCookie(): void
    {
        $session = $this->sessions->start('7', ['user_id' => 7]);
        $response = $this->client()->get('/me', [
            'Authorization' => 'Bearer nope',
            'Cookie' => Sessions::COOKIE . '=' . $session->token,
        ]);

        self::assertSame(401, $response->status());
        self::assertSame('The token is invalid or expired.', $response->json()['detail'] ?? null);
    }

    private function client(bool $cookies = true): TestClient
    {
        $app = Api::of([
            Route::post('/sessions', self::login(...)),
            Route::get('/me', self::me(...))->requireSession(),
            Route::delete('/sessions', self::logout(...))->requireSession(),
        ]);
        $app->container->instance(Sessions::class, $this->sessions);
        $app->container->instance(RequireSession::class, new RequireSession($this->sessions, $cookies));

        return new TestClient($app);
    }

    private static function login(Sessions $sessions): ResponseInterface
    {
        $session = $sessions->start('7', ['user_id' => 7]);

        return JsonResponse::ok(['csrf' => $session->csrf()])->withHeader('Set-Cookie', $sessions->cookie($session));
    }

    /**
     * @return array{user_id: int}
     */
    private static function me(Session $session): array
    {
        return ['user_id' => $session->int('user_id')];
    }

    private static function logout(Session $session, Sessions $sessions): ResponseInterface
    {
        $sessions->end($session);

        return JsonResponse::noContent()->withHeader('Set-Cookie', $sessions->cookie(null));
    }
}
