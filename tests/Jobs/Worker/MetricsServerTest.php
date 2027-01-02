<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Jobs\Worker\ChildProcess;
use Orbel\Jobs\Worker\MetricsServer;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Workshop;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MetricsServerTest extends TestCase
{
    public function testAnswersToAReader(): void
    {
        $address = Service::closed();
        $server = MetricsServer::listen($address);
        [$reader, $file] = self::reader($address);

        self::serveUntilTheEnd(
            $server,
            $reader,
            static fn(string $path): OutgoingResponse => new OutgoingResponse(200, "is {$path}"),
        );

        self::assertSame('is /metrics', file_get_contents($file));
    }

    public function testDoesNotWaitForASlowAnswer(): void
    {
        $address = Service::closed();
        $server = MetricsServer::listen($address);
        $connection = stream_socket_client("tcp://{$address}");
        self::assertIsResource($connection);
        fwrite($connection, "GET / HTTP/1.1\r\n\r\n");
        $start = hrtime(true);

        $server->serve(1.0, static fn(): OutgoingResponse => new OutgoingResponse(200, (string) sleep(3)));
        [$reader, $file] = self::reader($address);
        self::serveUntilTheEnd($server, $reader, static fn(): OutgoingResponse => new OutgoingResponse(200, 'quick'));

        self::assertSame('quick', file_get_contents($file));
        self::assertLessThan(2_500_000_000, hrtime(true) - $start);
    }

    public function testRefusesReadersWhenTooManyWait(): void
    {
        $address = Service::closed();
        $server = MetricsServer::listen($address);
        $silent = array_map(static fn(): mixed => stream_socket_client("tcp://{$address}"), range(1, 8));
        $answer = static fn(): OutgoingResponse => new OutgoingResponse(204);
        array_map(static fn() => $server->serve(1.0, $answer), $silent);
        $late = stream_socket_client("tcp://{$address}");
        self::assertIsResource($late);

        $server->serve(1.0, static fn(): OutgoingResponse => new OutgoingResponse(204));

        self::assertSame('', stream_get_contents($late));
    }

    public function testRefusesAPortThatAnotherProgramHas(): void
    {
        $address = Service::address();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'The worker cannot show its health: another program has this port, or this machine refuses this address. '
            . 'Change METRICS_WORKER_PORT or METRICS_HOST (O17).',
        );

        MetricsServer::listen($address);
    }

    public function testNeverShowsTheNameOfAMachineThatDoesNotExist(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'The worker cannot show its health: another program has this port, or this machine refuses this address. '
            . 'Change METRICS_WORKER_PORT or METRICS_HOST (O17).',
        );

        MetricsServer::listen('secret.invalid:9465');
    }

    public function testLeavesThePortBeforeAnotherWork(): void
    {
        $address = Service::closed();
        $isFree = false;

        MetricsServer::listen($address)->closeThen(static function () use ($address, &$isFree): void {
            $isFree = is_resource(stream_socket_server("tcp://{$address}"));
        });

        self::assertTrue($isFree);
    }

    public function testLeavesThePortDuringASlowAnswer(): void
    {
        $address = Service::closed();
        $server = MetricsServer::listen($address);
        $reader = stream_socket_client("tcp://{$address}");
        self::assertIsResource($reader);
        fwrite($reader, "GET / HTTP/1.1\r\n\r\n");
        $server->serve(1.0, static fn(): OutgoingResponse => new OutgoingResponse(200, (string) sleep(15)));

        $server->closeThen(static fn() => Children::waitUntil(static fn(): bool => self::isFree($address)));

        self::assertTrue(self::isFree($address));
    }

    private static function isFree(string $address): bool
    {
        try {
            MetricsServer::listen($address);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /** @return array{ChildProcess, string} what it reads goes to the file */
    private static function reader(string $address): array
    {
        $file = Workshop::folder() . '/read';
        $read = static fn(): string|false => file_get_contents("http://{$address}/metrics");

        return [Children::start(static fn() => file_put_contents($file, (string) $read())), $file];
    }

    /** @param Closure(string): OutgoingResponse $answer */
    private static function serveUntilTheEnd(MetricsServer $server, ChildProcess $reader, Closure $answer): void
    {
        Children::waitUntil(static function () use ($server, $reader, $answer): bool {
            $server->serve(0.05, $answer);
            $reader->look();

            return $reader->hasEnded;
        });
    }
}
