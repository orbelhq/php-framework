<?php

declare(strict_types=1);

namespace Orbel\Persistence\Transaction;

use Closure;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;

/** @internal */
final readonly class Retry
{
    /** @param int $longest the longest first wait, in microseconds */
    public function __construct(private Failure $failure, private int $tries, private int $longest) {}

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Closure $work): mixed
    {
        for ($try = 1; $try < $this->tries; ++$try) {
            try {
                return $work();
            } catch (DatabaseError $error) {
                $this->wait($error, $try);
            }
        }

        return $work();
    }

    /** The wait depends on chance, so that two programs that met do not meet again. */
    private function wait(DatabaseError $error, int $try): void
    {
        if ($error->failure !== $this->failure) {
            throw $error;
        }

        usleep(random_int(intdiv($this->longest, 10), $this->longest) * $try);
    }
}
