<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use Closure;
use Generator;

/**
 * Gives the content of an answer to its caller, and keeps why it did not arrive whole (P5, O3).
 *
 * @internal
 */
final class Sending
{
    private const int BYTES = 65_536;

    private const int NANOSECONDS = 1_000_000_000;

    private const string TOO_SLOW = 'send_timeout';

    private const int MOST_SECONDS = 300;

    /** The one of `write_idle` in the Caddyfile, which cuts a caller that reads nothing. */
    private const int SECONDS_OF_SILENCE = 30;

    /** Empty while the server takes everything. */
    public private(set) string $reason = '';

    /**
     * @param Closure(): bool $isCut says if the connection is closed
     * @param Closure(): bool $isStopping says if the server has no more time
     */
    public function __construct(
        private readonly Closure $isCut,
        private readonly Closure $isStopping,
        private readonly int $mostSeconds = self::MOST_SECONDS,
        private readonly int $secondsOfSilence = self::SECONDS_OF_SILENCE,
    ) {}

    /** @param iterable<string> $pieces the rest is not read when the sending stops */
    public function pieces(iterable $pieces): void
    {
        $end = hrtime(true) + $this->mostSeconds * self::NANOSECONDS;

        foreach (self::cut($pieces) as $index => $piece) {
            $start = hrtime(true);
            $this->reason = match (true) {
                $start >= $end => self::TOO_SLOW,
                // The first piece always leaves: most answers have only one.
                $index > 0 && ($this->isStopping)() => 'server_shutdown',
                default => $this->send($piece, $start),
            };

            if ($this->reason !== '') {
                return;
            }
        }
    }

    /**
     * The server counts its time of silence again at each 64 KB: a larger piece could wait several times longer.
     *
     * @param iterable<string> $pieces
     * @return Generator<int, string>
     */
    private static function cut(iterable $pieces): Generator
    {
        foreach ($pieces as $piece) {
            for ($start = 0; $start < strlen($piece); $start += self::BYTES) {
                yield substr($piece, $start, self::BYTES);
            }
        }
    }

    /** @return string why the connection is closed, empty when it is open */
    private function send(string $piece, int $start): string
    {
        file_put_contents('php://output', $piece);

        return match (true) {
            !($this->isCut)() => '',
            hrtime(true) - $start >= $this->secondsOfSilence * self::NANOSECONDS => self::TOO_SLOW,
            default => 'client_disconnected',
        };
    }
}
