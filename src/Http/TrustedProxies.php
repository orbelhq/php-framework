<?php

declare(strict_types=1);

namespace Orbel\Http;

use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The proxies in front of the API, from `TRUSTED_PROXIES` (`10.0.0.0/8,192.168.1.10`): behind them, the address of
 * the client is the last address of `X-Forwarded-For` that is not a trusted proxy. With none, the header is never
 * read, so that a client cannot forge its address.
 */
final readonly class TrustedProxies
{
    /**
     * @var list<array{string, int}> each range as its packed address and its prefix length
     */
    private array $ranges;

    public function __construct(string $ranges = '')
    {
        $parsed = [];

        foreach (explode(',', $ranges) as $entry) {
            $entry = trim($entry);

            if ($entry !== '') {
                $parsed[] = self::range($entry);
            }
        }

        $this->ranges = $parsed;
    }

    /**
     * The address of the client: `REMOTE_ADDR`, or, when it is a trusted proxy, the addresses of `X-Forwarded-For`
     * read from the right up to the first one that is not a trusted proxy. An entry that is not an address stops
     * the reading.
     */
    public function clientIp(ServerRequestInterface $request): string
    {
        $remote = $request->getServerParams()['REMOTE_ADDR'] ?? '';
        $client = is_string($remote) ? $remote : '';

        if (!$this->trusts($client)) {
            return $client;
        }

        $forwarded = explode(',', implode(',', $request->getHeader('X-Forwarded-For')));

        foreach (array_reverse($forwarded) as $address) {
            $address = trim($address);

            if (self::pack($address) === null) {
                break;
            }

            $client = $address;

            if (!$this->trusts($address)) {
                break;
            }
        }

        return $client;
    }

    private function trusts(string $address): bool
    {
        $packed = self::pack($address);

        if ($packed === null) {
            return false;
        }

        foreach ($this->ranges as [$network, $bits]) {
            $sameFamily = strlen($network) === strlen($packed);

            if ($sameFamily && self::prefix($packed, $bits) === self::prefix($network, $bits)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{string, int}
     */
    private static function range(string $entry): array
    {
        $parts = explode('/', $entry, 2);
        $packed = self::pack($parts[0]);
        $length = $packed === null ? 0 : strlen($packed) * 8;
        $bits = $parts[1] ?? (string) $length;

        if ($packed === null || !ctype_digit($bits) || (int) $bits > $length) {
            throw new InvalidArgumentException(
                sprintf('TRUSTED_PROXIES holds "%s", not an address or a range.', $entry),
            );
        }

        return [$packed, (int) $bits];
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
    private static function pack(string $address): ?string
    {
        $packed = @inet_pton($address);

        if (!is_string($packed)) {
            return null;
        }

        $mapped = str_repeat("\0", 10) . "\xff\xff";

        return strlen($packed) === 16 && str_starts_with($packed, $mapped) ? substr($packed, 12) : $packed;
    }
}
