<?php

declare(strict_types=1);

namespace Orbel\Throttle;

use Orbel\Http\ProblemDetails;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Limits each client (by IP address) to `$requests` per window of `$seconds`, counted in the cache.
 * Beyond it, answers `429` with `Retry-After`. Every response carries the `RateLimit-*` headers.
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
        $count = $this->cache->get($key, 0);
        $count = (is_int($count) ? $count : 0) + 1;
        $this->cache->set($key, $count, $this->seconds);
        $reset = ($window + 1) * $this->seconds - $now;

        $response = $count > $this->requests ? self::tooMany($reset) : $handler->handle($request);

        return $response
            ->withHeader('RateLimit-Limit', (string) $this->requests)
            ->withHeader('RateLimit-Remaining', (string) max(0, $this->requests - $count))
            ->withHeader('RateLimit-Reset', (string) $reset);
    }

    private static function tooMany(int $reset): ResponseInterface
    {
        $detail = sprintf('Retry in %d seconds.', $reset);

        return ProblemDetails::response(429, $detail, headers: ['Retry-After' => (string) $reset]);
    }

    private static function client(ServerRequestInterface $request): string
    {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        return is_string($address) ? $address : '';
    }
}
