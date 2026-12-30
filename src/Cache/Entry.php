<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Orbel\Application\UnreadableView;

/**
 * What the cache keeps by one name.
 *
 * @internal
 */
final readonly class Entry
{
    /** A query that lasts longer is run by another request too. */
    private const int SECONDS_OF_A_TURN = 10;

    private const int MICROSECONDS_BETWEEN_LOOKS = 50_000;

    /** To take a turn can write in the database, and to look only reads. */
    private const int LOOKS_BETWEEN_TURNS = 10;

    public function __construct(private CacheDriver $driver, private string $key, private int $seconds) {}

    /**
     * Only one request runs the query, and the others wait for what it keeps.
     *
     * @template T
     * @param Closure(string): T $read
     * @param Closure(): string $fresh
     * @return T
     */
    public function shown(Closure $read, Closure $fresh): mixed
    {
        $end = hrtime(true) + self::SECONDS_OF_A_TURN * 1_000_000_000;
        $kept = $this->kept($read);

        while ($kept === null && hrtime(true) < $end) {
            $hasTurn = $this->driver->takeTurn($this->key, self::SECONDS_OF_A_TURN);

            if ($hasTurn !== false) {
                return $hasTurn === true ? $this->inTurn($read, $fresh) : $read($fresh());
            }

            $kept = $this->waitForTheOther($read);
        }

        return $kept ?? $read($fresh());
    }

    /**
     * @template T
     * @param Closure(string): T $read
     * @return ?T
     */
    private function waitForTheOther(Closure $read): mixed
    {
        for ($look = 0; $look < self::LOOKS_BETWEEN_TURNS; $look++) {
            usleep(self::MICROSECONDS_BETWEEN_LOOKS);
            $kept = $this->kept($read);

            if ($kept !== null) {
                return $kept;
            }
        }

        return null;
    }

    /**
     * @template T
     * @param Closure(string): T $read
     * @param Closure(): string $fresh
     * @return T
     */
    private function inTurn(Closure $read, Closure $fresh): mixed
    {
        try {
            // The one before may have kept it since the last look.
            return $this->kept($read) ?? $read($this->keep($fresh()));
        } finally {
            $this->driver->endTurn($this->key);
        }
    }

    /**
     * @template T
     * @param Closure(string): T $read
     * @return ?T
     */
    private function kept(Closure $read): mixed
    {
        $text = $this->driver->read($this->key);

        try {
            return $text === null ? null : $read($text);
        } catch (UnreadableView) {
            return null;
        }
    }

    private function keep(string $text): string
    {
        $this->driver->write($this->key, $text, $this->seconds);

        return $text;
    }
}
