<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Nyholm\Psr7\ServerRequest;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Foundation\LocalOnly;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LocalOnlyTest extends TestCase
{
    #[TestWith(['127.0.0.1', 'evil.example', true])]
    #[TestWith(['::1', 'evil.example:8000', true])]
    #[TestWith(['::ffff:127.0.0.1', '192.168.1.20', true])]
    #[TestWith(['127.0.0.1', 'localhost:8000', false])]
    #[TestWith(['127.0.0.1', 'LOCALHOST', false])]
    #[TestWith(['127.0.0.1', '127.0.0.2', false])]
    #[TestWith(['127.0.0.1', '[::1]:8000', false])]
    #[TestWith(['127.0.0.1', '[::ffff:127.0.0.1]', false])]
    #[TestWith(['10.0.0.1', 'evil.example', false])]
    #[TestWith(['128.0.0.1', 'evil.example', false])]
    #[TestWith(['::2', 'evil.example', false])]
    public function testARequestOfThisComputerToAnotherHostIsMisdirected(
        string $client,
        string $host,
        bool $refused,
    ): void {
        $request = new ServerRequest('GET', 'http://' . $host . '/', serverParams: ['REMOTE_ADDR' => $client]);

        self::assertSame($refused, LocalOnly::misdirected($request));
    }

    public function testARequestWithoutAClientAddressIsNeverMisdirected(): void
    {
        self::assertFalse(LocalOnly::misdirected(new ServerRequest('GET', 'http://evil.example/')));
    }

    public function testARequestOfThisComputerWithoutAHostIsMisdirected(): void
    {
        self::assertTrue(LocalOnly::misdirected(new ServerRequest('GET', '/', serverParams: ['REMOTE_ADDR' => '::1'])));
    }

    public function testInDebugALocalApiOnlyAnswersRequestsToLocalhost(): void
    {
        $send = static fn(bool $debug, string $host): TestResponse => new TestResponse(
            (new Application(new Container(), new Router(), new VersionPolicy(), $debug))->handle(
                new ServerRequest('GET', 'http://' . $host . '/health', serverParams: ['REMOTE_ADDR' => '127.0.0.1']),
            ),
        );
        $rebound = $send(true, 'evil.example');

        self::assertSame(421, $rebound->status());
        self::assertSame('Misdirected Request', $rebound->json()['title'] ?? null);
        self::assertSame('This API only answers on localhost.', $rebound->json()['detail'] ?? null);
        self::assertNotSame('', $rebound->header('X-Request-Id'));
        self::assertSame(200, $send(true, 'localhost')->status());
        self::assertSame(200, $send(false, 'evil.example')->status());
    }
}
