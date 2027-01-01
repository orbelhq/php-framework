<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

/**
 * Keeps what the threads of a program have to send, until the one that sends takes it (O25).
 *
 * APCu is off in a terminal where an action runs alone: nothing is kept there.
 *
 * @internal
 */
final readonly class SendingQueue
{
    /** Only a part of the memory that the threads share: the limits of the callers are there too. */
    private const int MOST_BYTES = 4_194_304;

    private const int MICROSECONDS_TO_STORE = 100_000;

    /** What a process that died left here goes away. */
    private const int SECONDS_TO_LIVE = 3_600;

    /** @param string $name such as `failures` */
    public function __construct(private string $name, private int $mostBytes = self::MOST_BYTES) {}

    /** What finds no room is lost: a service that does not answer never fills the memory. */
    public function add(string $item): void
    {
        $size = strlen($item);
        $hasRoom = apcu_inc($this->key('bytes'), $size) <= $this->mostBytes;

        if (!$hasRoom || !apcu_store($this->key((string) apcu_inc($this->key('last'))), $item, self::SECONDS_TO_LIVE)) {
            apcu_dec($this->key('bytes'), $size);
        }
    }

    /** @return ?string the oldest one, that nobody else receives, or null when nothing waits */
    public function take(): ?string
    {
        $settled = 0;

        do {
            $before = $this->count('taken');

            if ($before >= $this->count('last')) {
                // A process that died in the middle did not give its room back.
                apcu_store($this->key('bytes'), 0);

                return null;
            }

            apcu_add($this->key('taken'), 0);
            $isMine = apcu_cas($this->key('taken'), $before, $before + 1);
            $settled = $isMine ? $this->waitFor($before + 1, $settled) : $settled;
            $item = $isMine ? $this->read($before + 1) : null;
        } while ($item === null);

        return $item;
    }

    public function isEmpty(): bool
    {
        return $this->count('taken') >= $this->count('last');
    }

    /**
     * Its number comes just before an item, so it can be missing for a moment, or for ever when its process died there.
     *
     * @param int $settled the last number that one wait was already enough for
     * @return int the same, after this item
     */
    private function waitFor(int $number, int $settled): int
    {
        if ($number <= $settled || apcu_exists($this->key((string) $number))) {
            return $settled;
        }

        $last = $this->count('last');
        usleep(self::MICROSECONDS_TO_STORE);

        return $last;
    }

    private function read(int $number): ?string
    {
        $key = $this->key((string) $number);
        $item = apcu_fetch($key);

        if (!is_string($item)) {
            return null;
        }

        apcu_delete($key);
        apcu_dec($this->key('bytes'), strlen($item));

        return $item;
    }

    /** @param string $end `last` for the ones that came, `taken` for the ones that left */
    private function count(string $end): int
    {
        $count = apcu_fetch($this->key($end));

        return is_int($count) ? $count : 0;
    }

    private function key(string $end): string
    {
        return "orbel:to-send:{$this->name}:{$end}";
    }
}
