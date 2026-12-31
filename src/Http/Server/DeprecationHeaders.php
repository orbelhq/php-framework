<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Routing\Deprecation;

/**
 * RFC 9745 for `Deprecation` and its link, RFC 8594 for `Sunset`.
 *
 * @internal
 */
final class DeprecationHeaders
{
    /** RFC 9110, section 5.6.7 */
    private const string DATE = 'D, d M Y H:i:s \G\M\T';

    public static function addTo(OutgoingResponse $response, Deprecation $end): OutgoingResponse
    {
        $isLink = static fn(string $value, string $name): bool => strtolower($name) === 'link';
        $name = array_find_key($response->headers, $isLink) ?? 'Link';
        $others = isset($response->headers[$name]) ? "{$response->headers[$name]}, " : '';

        return $response->withHeadersOfTheCore([
            'Deprecation' => '@' . $end->since->getTimestamp(),
            'Sunset' => $end->until->format(self::DATE),
            $name => $others . "<{$end->guide}>; rel=\"deprecation\"",
        ]);
    }
}
