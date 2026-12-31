<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\CallMetrics;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\CallTrace;
use Orbel\Http\Client\HttpClient;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\JobCalls;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Tracing\Tracer;
use RuntimeException;

/** Another service, on this machine: it answers with what it received. */
final class Service
{
    /** @var array<string, array{string, resource}> the address and the process, by program */
    private static array $running = [];

    /** @return string such as `127.0.0.1:41873` */
    public static function address(string $program = __DIR__ . '/echo.php'): string
    {
        self::$running[$program] ??= self::start($program);

        return self::$running[$program][0];
    }

    /** @return array{string, resource} */
    private static function start(string $program): array
    {
        $address = self::closed();
        $command = [PHP_BINARY, '-S', $address, $program];
        $process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::wait($address);

        return [$address, $process === false ? throw new RuntimeException('No service.') : $process];
    }

    /** @return string of a port where nobody answers */
    public static function closed(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = $socket === false ? false : stream_socket_get_name($socket, remote: false);

        return $address === false ? throw new RuntimeException('No port.') : $address;
    }

    /** @param list<string> $hosts */
    public static function client(
        array $hosts = [],
        ?Closure $isInTransaction = null,
        Tracer $tracer = new Tracer(),
    ): HttpClient {
        apcu_clear_cache();

        return new HttpClient(
            [self::address(), ...$hosts],
            $isInTransaction ?? static fn(): bool => false,
            new CallTrace($tracer),
            new CallTime(),
            new JobCalls(),
            new Breaker(secondsOfAPause: 1),
            new CallMetrics(Metrics::ofTheProgram()),
        );
    }

    public static function requestDuring(CallTime $time, JobCalls $jobCalls): HttpRequest
    {
        apcu_clear_cache();

        return new HttpRequest(new HttpClient(
            [self::address()],
            static fn(): bool => false,
            new CallTrace(new Tracer()),
            $time,
            $jobCalls,
            new Breaker(),
            new CallMetrics(Metrics::ofTheProgram()),
        ));
    }

    public static function request(): HttpRequest
    {
        return new HttpRequest(self::client());
    }

    public static function url(string $path = '/orders'): string
    {
        return 'http://' . self::address() . $path;
    }

    /** @return array<string, string> what the service received */
    public static function headers(HttpResponse $response): array
    {
        $headers = [];

        foreach ((array) ($response->json()['headers'] ?? []) as $name => $value) {
            $headers[(string) $name] = is_string($value) ? $value : '';
        }

        return $headers;
    }

    private static function wait(string $address): void
    {
        for ($try = 0; $try < 200; ++$try) {
            set_error_handler(static fn(): bool => true);
            $connection = stream_socket_client("tcp://{$address}");
            restore_error_handler();

            if ($connection !== false) {
                return;
            }

            usleep(10_000);
        }

        throw new RuntimeException('The service does not start.');
    }
}
