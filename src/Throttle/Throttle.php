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
 * counter fails, the request answers `500` and the error is logged.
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
        $count = $this->counter->increment($key, $this->seconds);
        $reset = ($window + 1) * $this->seconds - $now;

        $response = $count > $this->requests
            ? self::tooMany($reset)
            : $handler->handle($request);

        return $this->tells($response, max(0, $this->requests - $count), $reset);
    }

    /**
     * The response with its limit. Of a limit inside another one, such as the one of a sign-in inside the one of the
     * API, the client reads the one that it reaches first.
     */
    private function tells(ResponseInterface $response, int $remaining, int $reset): ResponseInterface
    {
        $inner = $response->getHeaderLine('RateLimit-Remaining');

        return $inner !== '' && (int) $inner <= $remaining
            ? $response
            : $response
                ->withHeader('RateLimit-Limit', (string) $this->requests)
                ->withHeader('RateLimit-Remaining', (string) $remaining)
                ->withHeader('RateLimit-Reset', (string) $reset);
    }

    private static function tooMany(int $reset): ResponseInterface
    {
        $detail = sprintf('Retry in %d seconds.', $reset);

        return ProblemDetails::response(429, $detail)->withHeader('Retry-After', (string) $reset);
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
