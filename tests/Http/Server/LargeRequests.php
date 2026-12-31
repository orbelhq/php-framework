<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Closure;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Body\LargeBodies;

final class LargeRequests
{
    public const int LARGEST = 100_000;

    /**
     * Each request is served during the one before.
     *
     * @param ?Closure(): OutgoingResponse $last
     */
    public static function atOnce(int $requests, int $bytes, ?Closure $last = null): OutgoingResponse
    {
        $body = str_repeat('a', $bytes);
        $request = new Request('POST', '/v1/books', [], IncomingBody::of($body));
        $serve = $last ?? static fn(): OutgoingResponse => new OutgoingResponse(200);

        for ($left = $requests; $left > 0; --$left) {
            $serve = self::serving($request, $serve);
        }

        return $serve();
    }

    /**
     * @param Closure(): OutgoingResponse $work
     * @return Closure(): OutgoingResponse
     */
    private static function serving(Request $request, Closure $work): Closure
    {
        return static fn(): OutgoingResponse => LargeBodies::atOnce()->run($request, self::LARGEST, $work);
    }
}
