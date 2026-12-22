<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Foundation\Hosts;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HostsTest extends TestCase
{
    #[TestWith(['localhost:8000'])]
    #[TestWith(['LOCALHOST'])]
    #[TestWith(['localhost:'])]
    #[TestWith(['127.0.0.2'])]
    #[TestWith(['[::1]:8000'])]
    #[TestWith(['[::ffff:127.0.0.1]'])]
    public function testThisComputerIsAlwaysAHostOfTheApi(string $header): void
    {
        self::assertTrue(new Hosts()->own($header));
    }

    #[TestWith([''])]
    #[TestWith(['evil.example:8000'])]
    #[TestWith(['localhost.example'])]
    #[TestWith(['127.evil.example'])]
    #[TestWith(['128.0.0.1'])]
    #[TestWith(['[::2]'])]
    #[TestWith(['[7f00::1]'])]
    public function testAnotherHostIsNot(string $header): void
    {
        self::assertFalse(new Hosts(['api.example.com', '192.0.2.1'])->own($header));
    }

    #[TestWith(['API.example.com:8000'])]
    #[TestWith(['192.0.2.1:8000'])]
    #[TestWith(['[2001:db8:0:0::1]:443'])]
    public function testAListedHostIsOneOfTheApi(string $header): void
    {
        self::assertTrue(new Hosts(['Api.Example.com', '192.0.2.1', '2001:DB8::1'])->own($header));
    }

    public function testInDebugTheApiAnswersItsHostsOnly(): void
    {
        $refused = self::get('/v1/users', 'evil.example', debug: true);

        self::assertSame(421, $refused->status());
        self::assertSame('Misdirected Request', $refused->json()['title'] ?? null);
        self::assertSame('This API does not answer this host.', $refused->json()['detail'] ?? null);
        self::assertNotSame('', $refused->header('X-Request-Id'));
        self::assertSame(421, self::get('/docs', 'evil.example', debug: true)->status());
        self::assertSame(200, self::get('/docs', 'localhost', debug: true)->status());
    }

    public function testOutOfDebugTheHostIsCheckedWhenSomeAreListed(): void
    {
        $listed = ['api.example.com'];

        self::assertSame(404, self::get('/v1/users', 'evil.example')->status());
        self::assertSame(421, self::get('/v1/users', 'evil.example', $listed)->status());
        self::assertSame(404, self::get('/v1/users', 'api.example.com', $listed)->status());
    }

    public function testTheHealthCheckAnswersAnyHost(): void
    {
        self::assertSame(200, self::get('/health', '10.0.0.2:8000', ['api.example.com'], debug: true)->status());
    }

    /**
     * @param list<string> $listed
     */
    private static function get(string $path, string $host, array $listed = [], bool $debug = false): TestResponse
    {
        $container = new Container();
        $container->instance(Hosts::class, new Hosts($listed));

        return new TestClient(new Application($container, $debug))->get($path, ['Host' => $host]);
    }
}
