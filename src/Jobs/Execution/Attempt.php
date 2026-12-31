<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use DateTimeImmutable;
use Orbel\Persistence\Row;

/** @internal */
final readonly class Attempt
{
    /**
     * @param int $number it only goes up, so an older attempt that wakes up changes nothing (F6)
     * @param int $failures the ones before this attempt
     * @param int $unfinished how many attempts in a row, with this one, never said how they ended
     */
    private function __construct(
        public int $number,
        public int $failures,
        public int $unfinished,
        public DateTimeImmutable $firstAt,
    ) {}

    /** @param Row $job as it was before this attempt */
    public static function after(Row $job, DateTimeImmutable $now): self
    {
        return new self(
            $job->integer('attempts') + 1,
            $job->integer('failures'),
            $job->integer('unfinished_attempts') + 1,
            $job->isEmpty('first_attempt_at') ? $now : $job->time('first_attempt_at'),
        );
    }
}
