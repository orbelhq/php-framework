<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Persistence\Backup\BackupAges;
use Throwable;

/**
 * Stays on, and makes a copy as soon as the last one is more than 24 hours old (G11).
 *
 * @internal
 */
final readonly class DailyBackup
{
    public function __construct(
        private BackupAges $ages,
        private WorkerSignals $signals = new WorkerSignals(),
        private int $microsecondsBetweenTwoLooks = 1_000_000,
        private int $looksAfterAFailure = 3_600,
    ) {}

    /**
     * The first look is for what another program did not finish.
     *
     * @param Closure(): void $catchUp also writes in the logs why it fails
     */
    public function run(Closure $catchUp): void
    {
        $this->signals->listen();
        $isLate = true;

        while (!$this->signals->isStopping) {
            if ($isLate || $this->ages->isBackupDue()) {
                $isLate = !self::succeeds($catchUp);
                $this->wait($isLate ? $this->looksAfterAFailure : 0);
            }

            $this->wait(1);
        }
    }

    /** It counts by itself: nobody corrects the clock of the server in the middle. */
    private function wait(int $looks): void
    {
        for ($look = 0; $look < $looks && !$this->signals->isStopping; $look++) {
            $this->signals->pause($this->microsecondsBetweenTwoLooks);
        }
    }

    /** @param Closure(): void $catchUp */
    private static function succeeds(Closure $catchUp): bool
    {
        try {
            $catchUp();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
