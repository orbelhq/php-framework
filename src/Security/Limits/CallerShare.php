<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use Closure;

/**
 * How many of the places one caller can have at once, so that the others still find one (M3).
 *
 * @internal
 */
final readonly class CallerShare
{
    private string $owner;

    /**
     * @param string $caller the one of `PartitionKey`
     * @param int $most how many places this caller can have
     * @param int $all how many places there are for everybody
     */
    public function __construct(string $caller, private int $most, private int $all)
    {
        $this->owner = hash('xxh128', $caller);
    }

    /**
     * One thread counts and takes at a time: two together would each find the last place.
     *
     * @param string $files how the name of the file of each place begins
     * @param Closure(): ?resource $free takes a place that nobody has
     * @return ?resource
     */
    public function take(string $files, Closure $free): mixed
    {
        $turn = fopen("{$files}turn", 'ce');

        if ($turn === false || !flock($turn, LOCK_EX | LOCK_NB)) {
            return null;
        }

        try {
            return $this->taken($files) < $this->most ? $this->signed($free()) : null;
        } finally {
            fclose($turn);
        }
    }

    private function taken(string $files): int
    {
        $places = array_map(static fn(int $number): string => "{$files}{$number}", range(1, $this->all));

        return count(array_filter($places, $this->isMine(...)));
    }

    private function isMine(string $file): bool
    {
        $place = fopen($file, 'c+e');

        // A place that can be locked is free: the name in it is the one of its last caller. PHP closes it at the end.
        return $place !== false
            && !flock($place, LOCK_EX | LOCK_NB)
            && stream_get_contents($place) === $this->owner;
    }

    /**
     * @param ?resource $place
     * @return ?resource
     */
    private function signed(mixed $place): mixed
    {
        // A full disk would leave the name of the last caller.
        return $place !== null && fwrite($place, $this->owner) === strlen($this->owner) ? $place : null;
    }
}
