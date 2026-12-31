<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Closure;
use LogicException;
use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Jobs\Worker\Worker;

/**
 * Does the jobs whose time came, one after the other, until there are none (F23).
 *
 * @internal
 */
final readonly class DueJobs
{
    private const int MOST = 1_000;

    private const int SHOWN = 6;

    private Heartbeat $heartbeat;

    private TemporaryFiles $files;

    public function __construct()
    {
        $this->files = new TemporaryFiles();
        $this->heartbeat = new Heartbeat("{$this->files->prefix}-place", posix_getppid());
    }

    /** @param Closure(PlaceShare): Worker $hire */
    public function run(Closure $hire): void
    {
        $worker = $hire(new PlaceShare($this->files->prefix, 1));
        $done = [];

        while (count($done) <= self::MOST) {
            $result = $worker->workOnce($this->heartbeat);

            if ($result === null) {
                return;
            }

            if ($result->error !== null) {
                throw $result->error;
            }

            $done[] = $result->job;
        }

        $last = implode(' > ', array_slice($done, -self::SHOWN));

        throw new LogicException(
            'More than ' . self::MOST . " jobs follow each other, so they may never end. The last ones: {$last} (F23).",
        );
    }
}
