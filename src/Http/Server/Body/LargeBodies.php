<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Closure;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\Request;
use Orbel\Security\Limits\CallerShare;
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

    private const int PLACES_OF_A_CALLER = 4;

    private const int SECONDS_TO_WAIT = 3;

    /** What PHP takes for an object, a list, a key and one more value, measured with `JsonBody::read`. */
    private const array BYTES_OF_A_SIGN = ['{' => 264, '[' => 233, ':' => 200, ',' => 50];

    /** Above, one body is read at a time, in one of the eight places. */
    private const int USUAL_MEMORY = 8_388_608;

    /** @param string $caller the one of `PartitionKey` */
    public function __construct(private string $caller) {}

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Request $request, int $maxBytes, Closure $work): mixed
    {
        // Received before it takes a place: a slow caller would keep it from the others.
        $places = self::placesFor(Body::pieces($request, $maxBytes));

        if ($places === null) {
            return $work();
        }

        $share = new CallerShare($this->caller, self::PLACES_OF_A_CALLER, self::PLACES);

        return new ConcurrencyLimit('large-body', $places, self::SECONDS_TO_WAIT, $share)->run($work);
    }

    /**
     * @param iterable<string> $pieces never the whole body: it has no place yet
     * @return ?int null when it does not wait
     */
    private static function placesFor(iterable $pieces): ?int
    {
        $bytes = 0;
        $memory = 0;

        foreach ($pieces as $piece) {
            $bytes += strlen($piece);
            $memory += self::memoryOf($piece);
        }

        return match (true) {
            $bytes <= self::USUAL_BYTES => null,
            $memory > self::USUAL_MEMORY => 1,
            default => self::PLACES,
        };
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
