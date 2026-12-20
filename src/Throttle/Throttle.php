<?php

declare(strict_types=1);

namespace Orbel\Throttle;

use Orbel\Http\ProblemDetails;
use Orbel\Http\TrustedProxies;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 * Limits each client (by IP address) to `$requests` per window of `$seconds`, counted in the cache. Behind a load
 * balancer, `TRUSTED_PROXIES` names it, so that each client is counted by its own address. Beyond the limit, answers
 * `429` with `Retry-After`. Every response carries the `RateLimit-*` headers. When the cache fails, the request
 * answers `500` and the error is logged.
 */
final readonly class Throttle implements MiddlewareInterface
{
    public function __construct(
        private CacheInterface $cache,
        private int $requests = 60,
        private int $seconds = 60,
        private TrustedProxies $proxies = new TrustedProxies(),
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $now = time();
        $window = intdiv($now, $this->seconds);
        $client = hash('sha256', self::client($this->proxies->clientIp($request)));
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
     * Adds the request to the hits of the client and returns them. The cache of Orbel counts under its own lock,
     * shared by every worker of the machine, so that concurrent requests cannot read the same count; another
     * PSR-16 cache counts without a lock, and needs its own way to be exact (a Redis `INCR`, for example).
     */
    private function count(string $key): int
    {
        if (method_exists($this->cache, 'increment')) {
            $count = $this->cache->increment($key, $this->seconds);

            return is_int($count) ? $count : throw new RuntimeException('The cache counted something else.');
        }

        $count = $this->cache->get($key, 0);
        $count = (is_int($count) ? $count : 0) + 1;

        if (!$this->cache->set($key, $count, $this->seconds)) {
            throw new RuntimeException('The rate limit cannot be stored in the cache.');
        }

        return $count;
    }

    private static function tooMany(int $reset): ResponseInterface
    {
        $detail = sprintf('Retry in %d seconds.', $reset);

        return ProblemDetails::response(429, $detail, headers: ['Retry-After' => (string) $reset]);
    }

    /**
     * The address of a client, an IPv4 address mapped in IPv6 (`::ffff:1.2.3.4`) as IPv4, and an IPv6 address as
     * its /64 network: one IPv6 client owns a whole /64, and counting each address would give it a limit without end.
     */
    private static function client(string $address): string
    {
        $packed = TrustedProxies::pack($address);

        return match (true) {
            $packed === null => $address,
            strlen($packed) === 16 => bin2hex(substr($packed, 0, 8)),
            default => (string) inet_ntop($packed),
        };
    }
}
