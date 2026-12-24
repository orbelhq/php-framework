<?php

declare(strict_types=1);

namespace Orbel\Throttle;

use InvalidArgumentException;
use Orbel\Cache\BoundedCounter;
use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Cache\CounterFullException;
use Orbel\Http\HttpException;
use Orbel\Http\ProblemDetails;
use Orbel\Http\TrustedProxies;
use Orbel\Log\RequestId;
use Override;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Limits each client (by IP address) to 60 requests a minute, or what {@see allowing()} sets, counted by the
 * counter. Behind a load balancer, `TRUSTED_PROXIES` names it, so that each client is counted by its own address.
 * Beyond the limit, answers `429` with `Retry-After`. Every response carries its limit in `RateLimit-Policy`
 * and what is left of it in `RateLimit` (draft-ietf-httpapi-ratelimit-headers-12). When the counter fails, or gives no
 * number from 1, the request answers `503` and the error is logged. When it is full, the clients that it knows keep
 * their count, and the new ones share one by network: /16 in IPv4, /32 in IPv6. Past its bound of networks too, all the
 * others share a single one: no request ever passes uncounted.
 */
final class Throttle implements MiddlewareInterface
{
    private int $requests = 60;

    private int $seconds = 60;

    private readonly Counter $counter;

    /**
     * @param Counter $counter the cache of Orbel, whose files are bounded here, or one of the project, which bounds
     *                         what it holds itself
     */
    public function __construct(
        Counter $counter,
        private readonly TrustedProxies $proxies = new TrustedProxies(),
    ) {
        $this->counter = $counter instanceof Cache ? new BoundedCounter($counter) : $counter;
    }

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
        $count = $this->count($this->proxies->clientIp($request), $window);
        $reset = ($window + 1) * $this->seconds - $now;

        $response = $count > $this->requests
            ? self::tooMany($request, $reset)
            : $handler->handle($request);

        return $this->tells($response, max(0, $this->requests - $count), $reset);
    }

    /**
     * The requests of the client in the window, this one included. When the counter takes no new client, those of its
     * network; when it takes no new network, those of all the others together. What nothing counts is refused.
     */
    private function count(string $address, int $window): int
    {
        $shares = [
            'throttle' => self::client($address),
            'throttle-network' => self::network($address),
            'throttle-others' => 'all',
        ];

        foreach ($shares as $family => $client) {
            try {
                return $this->increment($family, $client, $window);
            } catch (CounterFullException) {
                continue;
            }
        }

        return $this->requests + 1;
    }

    /**
     * @throws CounterFullException when the counter takes no new key of this family
     * @throws PDOException when the database does not count, answered as that of any statement
     * @throws HttpException 503 when another counter does not count: nothing ran yet, the request can be sent again
     */
    private function increment(string $family, string $client, int $window): int
    {
        $hash = hash('sha256', $client);
        $key = sprintf('%s-%d-%d.%s.%d', $family, $this->requests, $this->seconds, $hash, $window);

        try {
            return self::known($this->counter->increment($key, $this->seconds));
        } catch (CounterFullException|PDOException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new HttpException(503, 'The API is busy. Try again in a moment.', $error)
                ->withHeaders(['Retry-After' => '1']);
        }
    }

    /**
     * A request that the counter counted makes one at least: less would let every request pass.
     */
    private static function known(int $count): int
    {
        return $count > 0
            ? $count
            : throw new UnexpectedValueException(sprintf('The counter gave %d, and not a number from 1.', $count));
    }

    /**
     * The response with its limit, `"60-per-60s";q=60;w=60`, and what is left until the end of its window,
     * `"60-per-60s";a=59;w=42`. A limit inside another one, such as the one of a sign-in inside the one of the API,
     * is listed beside it.
     */
    private function tells(ResponseInterface $response, int $remaining, int $reset): ResponseInterface
    {
        $policy = sprintf('"%d-per-%ds"', $this->requests, $this->seconds);

        return str_contains($response->getHeaderLine('RateLimit-Policy'), $policy)
            ? $response
            : $response
                ->withAddedHeader('RateLimit-Policy', sprintf('%s;q=%d;w=%d', $policy, $this->requests, $this->seconds))
                ->withAddedHeader('RateLimit', sprintf('%s;a=%d;w=%d', $policy, $remaining, $reset));
    }

    private static function tooMany(ServerRequestInterface $request, int $reset): ResponseInterface
    {
        $detail = sprintf('Retry in %d seconds.', $reset);

        return ProblemDetails::response(429, $detail, RequestId::instance($request))
            ->withHeader('Retry-After', (string) $reset);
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

    /**
     * The network that an address belongs to, as a registry gives it to one operator.
     */
    private static function network(string $address): string
    {
        $packed = TrustedProxies::pack($address);

        return $packed === null ? $address : bin2hex(substr($packed, 0, strlen($packed) === 16 ? 4 : 2));
    }
}
