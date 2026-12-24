<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Orbel\Http\TrustedProxies;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The PSR-7 request of the globals of PHP (`$_SERVER`, `$_COOKIE`, ...), with one `Host` header and a scheme that a
 * client cannot forge.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class GlobalRequest
{
    public function __construct(private TrustedProxies $proxies) {}

    /**
     * @throws InvalidArgumentException when the client sent a request that PSR-7 cannot hold, such as a `Host` with
     *                                  a port above 65535
     */
    public function read(): ServerRequestInterface
    {
        if (!$this->proxies->sentWith($_SERVER)) {
            unset($_SERVER['HTTP_X_FORWARDED_PROTO']); // the creator would take the scheme of any client from it
        }

        self::splitTarget();
        $factory = new Psr17Factory();

        return self::withOneHost(new ServerRequestCreator($factory, $factory, $factory, $factory)->fromGlobals());
    }

    /**
     * A client may name the whole URL, as it does for a proxy: its host then counts, not the header (RFC 9112 §3.2.2).
     */
    private static function splitTarget(): void
    {
        $target = $_SERVER['REQUEST_URI'] ?? '';

        if (is_string($target) && preg_match('#^https?://([^/?]*)(.*)$#i', $target, $parts) === 1) {
            $_SERVER['HTTP_HOST'] = $parts[1];
            $_SERVER['REQUEST_URI'] = str_starts_with($parts[2], '/') ? $parts[2] : '/' . $parts[2];
        }
    }

    /**
     * The creator adds the `Host` that the client sent after the one of the URI: the sent one is kept.
     */
    private static function withOneHost(ServerRequestInterface $request): ServerRequestInterface
    {
        $hosts = $request->getHeader('Host');

        return $hosts === [] ? $request : $request->withHeader('Host', $hosts[count($hosts) - 1]);
    }
}
