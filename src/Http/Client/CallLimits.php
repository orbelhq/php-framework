<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;
use Orbel\Clock\Duration;

/**
 * The time and the room that a gateway gives to a call.
 *
 * @internal
 */
final readonly class CallLimits
{
    private const int USUAL_MEGABYTES = 1;

    /** @param ?int $seconds null for the usual time */
    public function __construct(public ?int $seconds = null, public int $megabytes = self::USUAL_MEGABYTES) {}

    public function withTimeout(string $duration): self
    {
        $seconds = Duration::inSeconds($duration) ?? throw new LogicException(
            "Write withTimeout() as '30 seconds' or '2 minutes', not \"{$duration}\" (B40).",
        );

        return clone($this, ['seconds' => $seconds]);
    }

    public function withMaxMegabytes(int $megabytes): self
    {
        return $megabytes > 0
            ? clone($this, ['megabytes' => $megabytes])
            : throw new LogicException('withMaxMegabytes() accepts 1 or more (B40).');
    }

    public function refuseMoreThanUsual(): void
    {
        if ($this->seconds !== null || $this->megabytes !== self::USUAL_MEGABYTES) {
            throw new LogicException(
                'withTimeout() and withMaxMegabytes() are for background work. '
                . 'A route gives its calls more time with ->timeout(…) (B40).',
            );
        }
    }
}
