<?php

declare(strict_types=1);

namespace Orbel\Http;

use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The proxies in front of the API, from `TRUSTED_PROXIES` (`10.0.0.0/8,192.168.1.10`): behind them, the address of
 * the client is the last address of `X-Forwarded-For` that is not a trusted proxy, and the scheme of the request is
 * the one of `X-Forwarded-Proto`. With none, these headers are never read, so that a client cannot forge them.
 */
final readonly class TrustedProxies
{
    /** The first 12 bytes of an IPv4 address mapped in IPv6. */
    private const string MAPPED = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /**
     * @var array<int, array{string, int}> each range as its packed address and its prefix length
     */
    private array $ranges;

    public function __construct(string $ranges = '')
    {
        $entries = array_filter(
            array_map(trim(...), explode(',', $ranges)),
            static fn(string $entry): bool => $entry !== '',
        );
        $this->ranges = array_map(self::range(...), $entries);
    }

    /**
     * The address of the client: `REMOTE_ADDR`, or, when it is a trusted proxy, the addresses of `X-Forwarded-For`
     * read from the right up to the first one that is not a trusted proxy. An entry that is not an address stops
     * the reading.
     */
    public function clientIp(ServerRequestInterface $request): string
    {
        $client = self::remote($request->getServerParams());

        return $this->trusts($client) ? $this->forwardedClient($request, $client) : $client;
    }

    /**
     * Whether a trusted proxy sent the request of these `$_SERVER` values: its `X-Forwarded-*` headers can be read.
     *
     * @param array<array-key, mixed> $server
     */
    public function sentWith(array $server): bool
    {
        return $this->trusts(self::remote($server));
    }

    /**
     * @param array<array-key, mixed> $server
     */
    private static function remote(array $server): string
    {
        $remote = $server['REMOTE_ADDR'] ?? '';

        return is_string($remote) ? $remote : '';
    }

    /**
     * The first address from the right that is not a trusted proxy, else the last one read. The remote proxy is
     * trusted, so it is the answer only when no forwarded address can be read.
     */
    private function forwardedClient(ServerRequestInterface $request, string $proxy): string
    {
        $walked = [$proxy, ...self::forwarded($request)];

        return array_find($walked, fn(string $address): bool => !$this->trusts($address)) ?? end($walked);
    }

    /**
     * The addresses of `X-Forwarded-For` from the right, up to the first entry that is not an address.
     *
     * @return list<string>
     */
    private static function forwarded(ServerRequestInterface $request): array
    {
        $entries = explode(',', implode(',', $request->getHeader('X-Forwarded-For')));
        $addresses = array_map(trim(...), array_reverse($entries));
        $stop = array_find_key($addresses, static fn(string $address): bool => self::pack($address) === null);

        return array_slice($addresses, 0, $stop);
    }

    private function trusts(string $address): bool
    {
        $packed = self::pack($address);

        if ($packed === null) {
            return false;
        }

        return array_any(
            $this->ranges,
            static fn(array $range): bool => strlen($range[0]) === strlen($packed)
                && self::prefix($packed, $range[1]) === self::prefix($range[0], $range[1]),
        );
    }

    /**
     * @return array{string, int}
     */
    private static function range(string $entry): array
    {
        $parts = explode('/', $entry, 2);
        $packed = self::pack($parts[0]) ?? throw self::notARange($entry);
        $bits = self::bits(array_slice($parts, 1), strlen($packed) * 8);

        return [$packed, $bits ?? throw self::notARange($entry)];
    }

    /**
     * The prefix length written after the slash, or the whole address when none is; null when it does not fit.
     *
     * @param list<string> $written
     */
    private static function bits(array $written, int $length): ?int
    {
        return self::fitting($written[0] ?? (string) $length, $length);
    }

    private static function fitting(string $bits, int $length): ?int
    {
        $prefix = (int) $bits;

        return ctype_digit($bits) && $prefix <= $length ? $prefix : null;
    }

    private static function notARange(string $entry): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('TRUSTED_PROXIES holds "%s", not an address or a range.', $entry));
    }

    /**
     * The first bits of a packed address.
     */
    private static function prefix(string $packed, int $bits): string
    {
        $bytes = intdiv($bits, 8);
        $prefix = substr($packed, 0, $bytes);

        if ($bits % 8 === 0) {
            return $prefix;
        }

        return $prefix . chr(ord($packed[$bytes]) & (0xFF << (8 - $bits % 8)) & 0xFF);
    }

    /**
     * The packed form of an address, an IPv4 address mapped in IPv6 as IPv4; null for anything else.
     */
    public static function pack(string $address): ?string
    {
        $packed = inet_pton($address);

        return $packed === false ? null : self::unmapped($packed);
    }

    private static function unmapped(string $packed): string
    {
        return strlen($packed) === 16 && str_starts_with($packed, self::MAPPED) ? substr($packed, 12) : $packed;
    }
}
