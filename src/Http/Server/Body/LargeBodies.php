<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Closure;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\Request;
use Orbel\Security\Limits\ConcurrencyLimit;

/**
 * Serves the requests with a large body a few at a time, because their fields take much more memory (M3).
 *
 * @internal
 */
final readonly class LargeBodies
{
    private const int USUAL_BYTES = 65_536;

    private const int PLACES = 8;

    private const int SECONDS_TO_WAIT = 3;

    /** What PHP takes for an object, a list, a key and one more value, measured with `JsonBody::read`. */
    private const array BYTES_OF_A_SIGN = ['{' => 264, '[' => 233, ':' => 200, ',' => 50];

    /** Above, one body is read at a time, in one of the eight places. */
    private const int USUAL_MEMORY = 8_388_608;

    public static function atOnce(): self
    {
        return new self();
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Request $request, int $maxBytes, Closure $work): mixed
    {
        // Received before it takes a place: a slow caller would keep it from the others.
        $places = self::placesFor(Body::text($request, $maxBytes));

        return $places === null
            ? $work()
            : new ConcurrencyLimit('large-body', $places, self::SECONDS_TO_WAIT)->run($work);
    }

    /** @return ?int null when it does not wait */
    private static function placesFor(string $text): ?int
    {
        if (strlen($text) <= self::USUAL_BYTES) {
            return null;
        }

        return self::memoryOf($text) > self::USUAL_MEMORY ? 1 : self::PLACES;
    }

    private static function memoryOf(string $json): int
    {
        $memory = 0;

        foreach (self::BYTES_OF_A_SIGN as $sign => $bytes) {
            $memory += substr_count($json, $sign) * $bytes;
        }

        return $memory;
    }
}
