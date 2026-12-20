<?php

declare(strict_types=1);

namespace Orbel\Throttle;

use Orbel\Http\ProblemDetails;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 * Limits each client (by IP address) to `$requests` per window of `$seconds`, counted in the cache.
 * Beyond it, answers `429` with `Retry-After`. Every response carries the `RateLimit-*` headers. When the cache
 * fails, the request answers `500` and the error is logged.
 */
final readonly class Throttle implements MiddlewareInterface
{
    public function __construct(private CacheInterface $cache, private int $requests = 60, private int $seconds = 60) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $now = time();
        $window = intdiv($now, $this->seconds);
        $client = hash('sha256', self::client($request));
        $key = sprintf('throttle.%d.%d.%s.%d', $this->requests, $this->seconds, $client, $window);
        $count = $this->count($key);
        $reset = ($window + 1) * $this->seconds - $now;

        $response = $count > $this->requests ? self::tooMany($reset) : $handler->handle($request);

        return $response
            ->withHeader('RateLimit-Limit', (string) $this->requests)
            ->withHeader('RateLimit-Remaining', (string) max(0, $this->requests - $count))
            ->withHeader('RateLimit-Reset', (string) $reset);
    }

    /**
     * Adds the request to the hits of the client and returns them, under a lock shared by every worker of the
     * machine, so that concurrent requests cannot read the same count.
     */
    private function count(string $key): int
    {
        $lock = @fopen(sys_get_temp_dir() . '/orbel-throttle.lock', 'c');

        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('The rate limit lock cannot be taken.');
        }

        try {
            $count = $this->cache->get($key, 0);
            $count = (is_int($count) ? $count : 0) + 1;

            if (!$this->cache->set($key, $count, $this->seconds)) {
                throw new RuntimeException('The rate limit cannot be stored in the cache.');
            }

            return $count;
        } finally {
            fclose($lock);
        }
    }

    private static function tooMany(int $reset): ResponseInterface
    {
        $detail = sprintf('Retry in %d seconds.', $reset);

        return ProblemDetails::response(429, $detail, headers: ['Retry-After' => (string) $reset]);
    }

    private static function client(ServerRequestInterface $request): string
    {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';
        $address = is_string($address) ? $address : '';
        $packed = @inet_pton($address);

        // One IPv6 client owns a whole /64: counting each address would give it a limit without end.
        return is_string($packed) && strlen($packed) === 16 ? bin2hex(substr($packed, 0, 8)) : $address;
    }
}
