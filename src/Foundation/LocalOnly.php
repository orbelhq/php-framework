<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\TrustedProxies;
use Psr\Http\Message\ServerRequestInterface;

/**
 * In debug, the requests that this computer sends to another `Host` than localhost, which answer `421`: a page of
 * another site whose DNS name was rebound to `127.0.0.1` can never read the API, its `/docs` or its errors. The
 * client address is the one of the connection, never a forwarded one. Out of debug, a proxy may forward any `Host`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class LocalOnly
{
    public const string DETAIL = 'This API only answers on localhost.';

    private const string IPV6_LOOPBACK = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\1";

    public static function misdirected(ServerRequestInterface $request): bool
    {
        return self::fromHere($request) && !self::loopback($request->getUri()->getHost());
    }

    /**
     * Whether the connection comes from this computer.
     */
    private static function fromHere(ServerRequestInterface $request): bool
    {
        $client = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($client) && self::loopback($client);
    }

    /**
     * Whether the host is this computer: `localhost`, `127.0.0.0/8` or `::1`, mapped to IPv6 or not.
     */
    private static function loopback(string $host): bool
    {
        return strcasecmp($host, 'localhost') === 0
            || self::loopbackAddress((string) TrustedProxies::pack(trim($host, '[]')));
    }

    private static function loopbackAddress(string $address): bool
    {
        return $address === self::IPV6_LOOPBACK || (strlen($address) === 4 && $address[0] === "\x7f");
    }
}
