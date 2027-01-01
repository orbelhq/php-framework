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
    public const int LARGEST = 1_000_000;

    /**
     * Each request is served during the one before, and comes from another caller.
     *
     * @param ?Closure(): OutgoingResponse $last
     */
    public static function atOnce(int $requests, int $bytes, ?Closure $last = null): OutgoingResponse
    {
        return self::withBody(str_repeat('a', $bytes), $requests, $last);
    }

    /** @param ?Closure(): OutgoingResponse $last */
    public static function withBody(string $body, int $requests, ?Closure $last = null): OutgoingResponse
    {
        $callers = array_map(static fn(int $number): string => "ip:10.0.0.{$number}", range(1, $requests));

        return self::by($callers, $body, $last)();
    }

    /**
     * The last request is served while this caller has all the places that one caller can have.
     *
     * @param Closure(): OutgoingResponse $last
     */
    public static function duringTheOnesOf(string $caller, Closure $last): OutgoingResponse
    {
        return self::by(array_fill(0, 4, $caller), str_repeat('a', 65_537), $last)();
    }

    /**
     * @param list<string> $callers
     * @param ?Closure(): OutgoingResponse $last
     * @return Closure(): OutgoingResponse
     */
    private static function by(array $callers, string $body, ?Closure $last): Closure
    {
        $request = new Request('POST', '/v1/books', [], IncomingBody::of($body));
        $serve = $last ?? static fn(): OutgoingResponse => new OutgoingResponse(200);

        foreach ($callers as $caller) {
            $bodies = new LargeBodies($caller);
            $serve = static fn(): OutgoingResponse => $bodies->run($request, self::LARGEST, $serve);
        }

        return $serve;
    }
}
