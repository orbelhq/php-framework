<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Container\Container;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\Json;
use Orbel\Http\RequestId;
use Orbel\Http\RequestLog;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class RequestIdTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-log-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testEveryResponseCarriesANewId(): void
    {
        $client = new TestClient(self::app());
        $first = $client->get('/v1/ping')->header('X-Request-Id');

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $first);
        self::assertNotSame($first, $client->get('/v1/ping')->header('X-Request-Id'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $client->get('/v1/missing')->header('X-Request-Id'));
    }

    public function testASafeIdOfTheClientIsKeptAndReachesTheController(): void
    {
        $response = new TestClient(self::app())->get('/v1/ping', ['X-Request-Id' => 'abc-123.x_y']);

        self::assertSame('abc-123.x_y', $response->header('X-Request-Id'));
        self::assertSame(['data' => ['id' => 'abc-123.x_y']], $response->json());
    }

    public function testAnUnsafeIdOfTheClientIsReplaced(): void
    {
        $id = new TestClient(self::app())->get(
            '/v1/ping',
            ['X-Request-Id' => '<script>alert(1)</script>'],
        )->header('X-Request-Id');

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $id);
        self::assertSame(str_repeat('a', 64), RequestId::from(self::request(str_repeat('a', 64)))->value);
        self::assertNotSame(str_repeat('a', 65), RequestId::from(self::request(str_repeat('a', 65)))->value);
    }

    public function testTheLogWritesOneLinePerRequestWithoutTheQuery(): void
    {
        mkdir($this->directory);
        $file = $this->directory . '/log';
        $app = self::app();
        $app->log(new RequestLog(new Logger('debug', $file)));
        new TestClient($app)->get('/v1/ping?token=secret', ['X-Request-Id' => 'r1']);
        $line = (string) file_get_contents($file);

        self::assertMatchesRegularExpression(
            '#^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} INFO GET /v1/ping 200 \d+\.\d ms r1\n$#',
            $line,
        );
    }

    private static function app(): Application
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(self::versions(...));

        return $app;
    }

    private static function versions(Router $router): void
    {
        $router->version(1, self::routes(...));
    }

    private static function routes(Router $router): void
    {
        $router->get('/ping', static fn(RequestId $id): ResponseInterface => Json::ok(['id' => $id->value]));
    }

    private static function request(string $id): \Nyholm\Psr7\ServerRequest
    {
        return new \Nyholm\Psr7\ServerRequest('GET', '/', ['X-Request-Id' => $id]);
    }
}
