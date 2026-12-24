<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The path of a request as its client sent it. PSR-7 gives `//v1/users` as `/v1/users`: a proxy that guards `/v1/`
 * would let the first one pass, and the API answer it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class RequestPath
{
    /** After the scheme and the host, a path that starts with `//`. */
    private const string DOUBLED = '~^[^/?#]*//[^/?#]*(//[^?#]*)~';

    public static function of(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();
        // Without a host, the text of a URI hides the double slash too: HTTP/1.0 asks for none.
        $hosted = (string) $uri->withHost('host');

        return preg_match(self::DOUBLED, $hosted, $found) === 1 ? $found[1] : $uri->getPath();
    }
}
