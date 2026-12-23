<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\ServerRequest;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\RequestId;
use Orbel\Log\Logger;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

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
        $app = self::app(['APP_DEBUG' => 'true']);
        $app->container->instance(LoggerInterface::class, new Logger('debug', $file));
        new TestClient($app)->get('/v1/ping?token=secret', ['X-Request-Id' => 'r1']);
        $line = (string) file_get_contents($file);

        self::assertMatchesRegularExpression(
            '#^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} DEBUG GET /v1/ping 200 \d+\.\d ms \{"request_id":"r1"\}\n$#',
            $line,
        );
    }

    /**
     * @param array<string, string> $settings
     */
    private static function app(array $settings = []): Application
    {
        $ping = static fn(RequestId $id): array => ['id' => $id->value];

        return Api::with($settings)->version(1, [Route::get('/ping', $ping)]);
    }

    private static function request(string $id): ServerRequest
    {
        return new ServerRequest('GET', '/', ['X-Request-Id' => $id]);
    }
}
