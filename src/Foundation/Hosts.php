<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\TrustedProxies;

/**
 * The hosts of the API: this computer, and the names and addresses of `APP_HOSTS`. A page of another site whose DNS
 * name was rebound to the address of the API calls it by that name: it is not one of these hosts.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Hosts
{
    private const string IPV6_LOOPBACK = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\1";

    /**
     * @param list<string> $listed host names and IP addresses, without a port
     */
    public function __construct(public array $listed = []) {}

    /**
     * Whether a `Host` header, such as `api.example.com:8000`, names a host of the API.
     */
    public function own(string $header): bool
    {
        $host = trim((string) preg_replace('/:\d*\z/', '', $header), '[]');

        return self::isLoopback($host)
            || array_any($this->listed, static fn(string $listed): bool => self::areSame($listed, $host));
    }

    /**
     * Whether the host is this computer: `localhost`, `127.0.0.0/8` or `::1`, mapped to IPv6 or not.
     */
    private static function isLoopback(string $host): bool
    {
        return strcasecmp($host, 'localhost') === 0 || self::isLoopbackAddress((string) TrustedProxies::pack($host));
    }

    private static function isLoopbackAddress(string $address): bool
    {
        return $address === self::IPV6_LOOPBACK || (strlen($address) === 4 && $address[0] === "\x7f");
    }

    /**
     * Whether two hosts are the same name, in any case, or the same address, written in any form.
     */
    private static function areSame(string $listed, string $host): bool
    {
        $address = TrustedProxies::pack($listed);

        return $address === null ? strcasecmp($listed, $host) === 0 : $address === TrustedProxies::pack($host);
    }
}
