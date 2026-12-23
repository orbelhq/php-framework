<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Foundation\Hosts;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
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

    #[TestWith([''])]
    #[TestWith(['API_1.example.com:8000'])]
    #[TestWith(['192.0.2.1:'])]
    #[TestWith(['[2001:DB8::1]:443'])]
    #[TestWith(['xn--caf-dma.example'])]
    public function testAHostWithOrWithoutAPortIsWellFormed(string $header): void
    {
        self::assertTrue(Hosts::isWellFormed($header));
    }

    #[TestWith(['a:b'])]
    #[TestWith(['localhost:80:80'])]
    #[TestWith(['[::1'])]
    #[TestWith(['[::1]x'])]
    #[TestWith(['[:]'])]
    #[TestWith(['[192.0.2.1]'])]
    #[TestWith(['a%zz'])]
    #[TestWith(['2001:db8::1'])]
    #[TestWith(['user@api.example.com'])]
    #[TestWith(['api.example.com, evil.example'])]
    #[TestWith(["api.example.com\n"])]
    public function testAnythingElseIsMalformed(string $header): void
    {
        self::assertFalse(Hosts::isWellFormed($header));
    }

    /**
     * @param array<string, string> $settings
     */
    #[TestWith(['/v1/users', []])]
    #[TestWith(['/health', []])]
    #[TestWith(['/v1/users', ['APP_HOSTS' => 'api.example.com']])]
    public function testAMalformedHostAnswers400(string $path, array $settings): void
    {
        $refused = self::get($path, 'a:b', $settings);

        self::assertSame(400, $refused->status());
        self::assertSame('The Host header is malformed.', $refused->json()['detail'] ?? null);
        self::assertNotSame('', $refused->header('X-Request-Id'));
    }

    public function testInDebugTheApiAnswersItsHostsOnly(): void
    {
        $refused = self::get('/v1/users', 'evil.example', ['APP_DEBUG' => 'true']);

        self::assertSame(421, $refused->status());
        self::assertSame('Misdirected Request', $refused->json()['title'] ?? null);
        self::assertSame('This API does not answer this host.', $refused->json()['detail'] ?? null);
        self::assertNotSame('', $refused->header('X-Request-Id'));
        self::assertSame(421, self::get('/docs', 'evil.example', ['APP_DEBUG' => 'true'])->status());
        self::assertSame(200, self::get('/docs', 'localhost', ['APP_DEBUG' => 'true'])->status());
    }

    public function testOutOfDebugTheHostIsCheckedWhenSomeAreListed(): void
    {
        $listed = ['APP_HOSTS' => 'api.example.com'];

        self::assertSame(404, self::get('/v1/users', 'evil.example')->status());
        self::assertSame(421, self::get('/v1/users', 'evil.example', $listed)->status());
        self::assertSame(404, self::get('/v1/users', 'api.example.com', $listed)->status());
    }

    public function testTheHealthCheckAnswersAnyHost(): void
    {
        $settings = ['APP_HOSTS' => 'api.example.com', 'APP_DEBUG' => 'true'];

        self::assertSame(200, self::get('/health', '10.0.0.2:8000', $settings)->status());
    }

    /**
     * @param array<string, string> $settings
     */
    private static function get(string $path, string $host, array $settings = []): TestResponse
    {
        return new TestClient(Api::with($settings))->get($path, ['Host' => $host]);
    }
}
