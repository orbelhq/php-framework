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

    private function __construct(private ConcurrencyLimit $limit) {}

    public static function atOnce(): self
    {
        return new self(new ConcurrencyLimit('large-body', places: 8, seconds: 3));
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Request $request, int $maxBytes, Closure $work): mixed
    {
        // Received before it takes a place: a slow caller would keep it from the others.
        $isLarge = strlen(Body::text($request, $maxBytes)) > self::USUAL_BYTES;

        return $isLarge ? $this->limit->run($work) : $work();
    }
}
