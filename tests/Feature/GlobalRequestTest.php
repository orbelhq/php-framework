<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Foundation\GlobalRequest;
use Orbel\Http\TrustedProxies;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Override;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Each test runs in its own process: the request is read from the globals of PHP.
 */
#[RunTestsInSeparateProcesses]
final class GlobalRequestTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/v1/users';
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        $_SERVER['HTTP_HOST'] = 'api.test:8000';
    }

    public function testTheHostHeaderIsTheOneTheClientSent(): void
    {
        $_SERVER['HTTP_HOST'] = 'API.test:80';

        self::assertSame(['API.test:80'], self::request()->getHeader('Host'));
    }

    public function testARequestWithoutAHostHasNone(): void
    {
        unset($_SERVER['HTTP_HOST'], $_SERVER['SERVER_NAME']);

        self::assertSame([], self::request()->getHeader('Host'));
    }

    #[TestWith(['on', 'https://api.test:8000/v1/users'])]
    #[TestWith(['off', 'http://api.test:8000/v1/users'])]
    public function testTheSchemeIsTheOneOfTheConnection(string $https, string $uri): void
    {
        $_SERVER['HTTPS'] = $https;

        self::assertSame($uri, (string) self::request()->getUri());
    }

    #[TestWith(['api.test', 'http://api.test:8000/v1/users'])]
    #[TestWith(['api.test:443', 'http://api.test:443/v1/users'])]
    public function testAClientCannotForgeTheUri(string $host, string $uri): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $_SERVER['REQUEST_SCHEME'] = 'http';
        $_SERVER['SERVER_PORT'] = '8000';
        $_SERVER['HTTP_HOST'] = $host;

        self::assertSame($uri, (string) self::request('10.0.0.1')->getUri());
    }

    #[TestWith(['http://shop.test:8000/v1/users?page=2', '/v1/users', 'shop.test:8000'])]
    #[TestWith(['HTTPS://shop.test', '/', 'shop.test'])]
    #[TestWith(['//shop.test/v1', '/shop.test/v1', 'api.test:8000'])]
    public function testAWholeUrlNamesThePathAndTheHost(string $target, string $path, string $host): void
    {
        $_SERVER['REQUEST_URI'] = $target;
        $request = self::request();

        self::assertSame([$path, $host], [$request->getUri()->getPath(), $request->getHeaderLine('Host')]);
    }

    /**
     * PSR-7 hides the double slash that starts a path: a proxy that guards `/admin/` would let it pass.
     */
    #[TestWith(['//ping', 404])]
    #[TestWith(['///ping', 404])]
    #[TestWith(['//health', 404])]
    #[TestWith(['http://api.test//ping?a=//b', 404])]
    #[TestWith(['/ping//', 404])]
    #[TestWith(['/ping?a=//b', 200])]
    #[TestWith(['/ping/', 200])]
    public function testADoubleSlashIsAPathOfItsOwn(string $target, int $status): void
    {
        $_SERVER['REQUEST_URI'] = $target;
        $client = new TestClient(Api::of([Route::get('/ping', static fn(): array => [])]));

        $hosted = $client->send(self::request())->status();
        // HTTP/1.0 asks for no Host.
        $_SERVER['HTTP_HOST'] = '';

        self::assertSame([$status, $status], [$hosted, $client->send(self::request())->status()]);
    }

    public function testATrustedProxyGivesTheScheme(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        self::assertSame('https://api.test:8000/v1/users', (string) self::request('192.0.2.0/24')->getUri());
    }

    private static function request(string $trusted = ''): ServerRequestInterface
    {
        return new GlobalRequest(new TrustedProxies($trusted))->read();
    }
}
