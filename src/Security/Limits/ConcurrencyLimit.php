<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use Closure;
use Orbel\Security\PrivateFolder;

/**
 * Work that takes much memory is done a few at a time, in all the threads of the program.
 *
 * @internal
 */
final readonly class ConcurrencyLimit
{
    public function __construct(private string $name, private int $places, private float $seconds) {}

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Closure $work): mixed
    {
        $place = $this->wait();

        try {
            return $work();
        } finally {
            fclose($place);
        }
    }

    /** @return resource */
    private function wait(): mixed
    {
        $end = hrtime(true) + $this->seconds * 1_000_000_000;

        do {
            $place = $this->take();

            if ($place !== null) {
                return $place;
            }

            usleep(random_int(5_000, 20_000));
        } while (hrtime(true) < $end);

        throw new ConcurrencyLimitReached("{$this->places} works of the kind {$this->name} already run.");
    }

    /**
     * The system gives the place back when the program is killed.
     *
     * @return ?resource
     */
    private function take(): mixed
    {
        $folder = PrivateFolder::in(sys_get_temp_dir());

        // The first place is taken last: it is the only one of the works that are done one at a time.
        foreach (range($this->places, 1) as $number) {
            $file = fopen("{$folder}/" . getmypid() . "-{$this->name}-{$number}", 'c');

            if ($file !== false && flock($file, LOCK_EX | LOCK_NB)) {
                return $file;
            }
        }

        return null;
    }
}
