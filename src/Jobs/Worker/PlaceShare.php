<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Jobs\DeclaredJob;
use SplFileObject;

/**
 * Lets one kind of job have half of the places at most, and at least one (F18). The system frees the share of a process
 * that dies.
 *
 * @internal
 */
final readonly class PlaceShare
{
    /** @param string $files how the names of the files of this worker begin */
    public function __construct(private string $files, private int $most) {}

    /**
     * @template T
     * @param Closure(): T $work
     * @return ?T null also when these jobs have their share already
     */
    public function during(DeclaredJob $declared, Closure $work): mixed
    {
        $name = hash('xxh128', "{$declared->name} {$declared->event}");

        for ($number = 1; $number <= $this->most; ++$number) {
            $file = new SplFileObject("{$this->files}-{$name}-{$number}", 'c');

            if ($file->flock(LOCK_EX | LOCK_NB)) {
                return self::thenLeave($file, $work);
            }
        }

        return null;
    }

    /**
     * A program that the work leaves behind has the file too, and would keep the place.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private static function thenLeave(SplFileObject $file, Closure $work): mixed
    {
        try {
            return $work();
        } finally {
            $file->flock(LOCK_UN);
        }
    }
}
