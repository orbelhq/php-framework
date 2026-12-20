<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Http\Json;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\RequireSession;
use Orbel\Session\Session;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class SessionCookieTest extends TestCase
{
    private Cache $cache;

    private Sessions $sessions;

    protected function setUp(): void
    {
        $this->cache = new Cache(sys_get_temp_dir() . '/orbel-sessions-' . bin2hex(random_bytes(4)));
        $this->sessions = new Sessions($this->cache, 3600, cookies: true);
    }

    protected function tearDown(): void
    {
        $this->cache->clear();
    }

    public function testTheLoginSetsTheCookieAndReturnsTheCsrfToken(): void
    {
        $response = $this->client($this->sessions)->post('/sessions');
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
        $data = $response->json()['data'] ?? null;
        self::assertIsArray($data);
        self::assertIsString($data['csrf'] ?? null);
    }

    public function testTheCookieOpensTheSessionAndChangesNeedTheCsrfToken(): void
    {
        $session = $this->sessions->start(['user_id' => 7]);
        $client = $this->client($this->sessions);
        $cookie = ['Cookie' => 'theme=dark; __Host-orbel_session=' . $session->token];

        self::assertSame(['data' => ['user_id' => 7]], $client->get('/me', $cookie)->json());
        self::assertSame(403, $client->delete('/sessions', $cookie)->status());
        self::assertSame(403, $client->delete('/sessions', $cookie + ['X-CSRF-Token' => 'wrong'])->status());

        $logout = $client->delete('/sessions', $cookie + ['X-CSRF-Token' => $session->csrf()]);

        self::assertSame(204, $logout->status());
        self::assertSame($this->sessions->cookie(null), $logout->header('Set-Cookie'));
        self::assertSame(401, $client->get('/me', $cookie)->status());
    }

    public function testTheCookieOfAnOlderVersionStillOpensTheSession(): void
    {
        $session = $this->sessions->start(['user_id' => 7]);
        $response = $this->client($this->sessions)->get('/me', ['Cookie' => 'orbel_session=' . $session->token]);

        self::assertSame(['data' => ['user_id' => 7]], $response->json());
        self::assertSame('private, no-cache', $response->header('Cache-Control'));
    }

    public function testTheCookieIsIgnoredUnlessEnabled(): void
    {
        $session = $this->sessions->start(['user_id' => 7]);
        $response = $this->client(new Sessions($this->cache))->get(
            '/me',
            ['Cookie' => 'orbel_session=' . $session->token],
        );

        self::assertSame(401, $response->status());
        self::assertSame('A bearer token is required.', $response->json()['detail'] ?? null);
    }

    private function client(Sessions $sessions): TestClient
    {
        $container = new Container();
        $container->instance(Sessions::class, $sessions);
        $app = new Application($container, new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->post('/sessions', static function (Sessions $sessions): ResponseInterface {
                $session = $sessions->start(['user_id' => 7]);

                return Json::created(['csrf' => $session->csrf()])->withHeader(
                    'Set-Cookie',
                    $sessions->cookie($session),
                );
            });
            $router->get(
                '/me',
                static fn(Session $session): array => ['user_id' => $session->get('user_id')],
            )->middleware(RequireSession::class);
            $router->delete('/sessions', static function (Session $session, Sessions $sessions): ResponseInterface {
                $sessions->end($session);

                return Json::noContent()->withHeader('Set-Cookie', $sessions->cookie(null));
            })->middleware(RequireSession::class);
        });

        return new TestClient($app);
    }
}
