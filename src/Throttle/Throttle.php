<?php

declare(strict_types=1);

namespace Orbel\Throttle;

use InvalidArgumentException;
use Orbel\Cache\Counter;
use Orbel\Http\ProblemDetails;
use Orbel\Http\TrustedProxies;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Limits each client (by IP address) to 60 requests a minute, or what {@see allowing()} sets, counted by the
 * counter. Behind a load balancer, `TRUSTED_PROXIES` names it, so that each client is counted by its own address.
 * Beyond the limit, answers `429` with `Retry-After`. Every response carries the `RateLimit-*` headers. When the
 * counter fails, the request answers `500` and the error is logged. A request is counted once per limit, even when it
 * passes the throttle again, as a tool call of `/mcp` does: the request carries its count.
 */
final class Throttle implements MiddlewareInterface
{
    private int $requests = 60;

    private int $seconds = 60;

    public function __construct(
        private readonly Counter $counter,
        private readonly TrustedProxies $proxies = new TrustedProxies(),
    ) {}

    /**
     * A copy that allows this many requests per client in this many seconds (60 in 60 by default).
     *
     * @throws InvalidArgumentException when it allows less than 1 request or in less than 1 second
     */
    public function allowing(int $requests, int $seconds): self
    {
        if ($requests < 1 || $seconds < 1) {
            throw new InvalidArgumentException(
                sprintf('A throttle allows 1 request or more in 1 second or more, not %d in %d.', $requests, $seconds),
            );
        }

        $copy = clone $this;
        $copy->requests = $requests;
        $copy->seconds = $seconds;

        return $copy;
    }

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $now = time();
        $window = intdiv($now, $this->seconds);
        $client = hash('sha256', self::client($this->proxies->clientIp($request)));
        $key = sprintf('throttle.%d.%d.%s.%d', $this->requests, $this->seconds, $client, $window);
        $count = $this->count($request, $key);
        $reset = ($window + 1) * $this->seconds - $now;

        $response = $count > $this->requests
            ? self::tooMany($reset)
            : $handler->handle($request->withAttribute($key, $count));

        return $response
            ->withHeader('RateLimit-Limit', (string) $this->requests)
            ->withHeader('RateLimit-Remaining', (string) max(0, $this->requests - $count))
            ->withHeader('RateLimit-Reset', (string) $reset);
    }

    /**
     * The count this request already took under the key, or a new one.
     */
    private function count(ServerRequestInterface $request, string $key): int
    {
        $counted = $request->getAttribute($key);

        return is_int($counted) ? $counted : $this->counter->increment($key, $this->seconds);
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
