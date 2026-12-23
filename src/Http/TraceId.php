<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The id of the trace that a request belongs to, which its `traceparent` names (W3C Trace Context): the lines of the
 * log carry it as `trace_id`, so that they are found with those of the other services.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class TraceId
{
    public const string HEADER = 'traceparent';

    /**
     * A version, a trace of 16 bytes, a parent of 8 and the flags. The version is not `ff`, no id is all zeros, and
     * only a version after `00` may add something at the end.
     */
    private const string SHAPE = '/^(?!ff|00-.{53})[0-9a-f]{2}-(?!0{32})([0-9a-f]{32})-(?!0{16})[0-9a-f]{16}'
        . '-[0-9a-f]{2}(?:-|\z)/';

    public function __construct(public string $value) {}

    /**
     * The trace of the request, or null without a valid `traceparent`.
     */
    public static function from(ServerRequestInterface $request): ?self
    {
        return preg_match(self::SHAPE, $request->getHeaderLine(self::HEADER), $match) === 1
            ? new self($match[1])
            : null;
    }
}
