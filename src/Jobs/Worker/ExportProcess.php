<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Http\Client\ExportSender;

/**
 * Sends what the worker has to send in a process of its own, so that a silent service keeps no job waiting (O25).
 *
 * @internal
 */
final class ExportProcess
{
    private const int SECONDS_TO_END = 2;

    private const int MICROSECONDS_BETWEEN_TWO_LOOKS = 10_000;

    private ?ChildProcess $process = null;

    public function __construct(private readonly ExportSender $sender) {}

    /** @param Closure(Closure(): void): void $alone does this without what belongs to the main process */
    public function look(Closure $alone): void
    {
        $this->process?->look();

        if (($this->process->hasEnded ?? true) && $this->sender->hasWork()) {
            $this->process = ChildProcess::start(fn() => $alone($this->sender->send(...)));
        }
    }

    /** When the other process does not end, the service is silent: nothing more would leave. */
    public function sendTheRest(): void
    {
        $end = hrtime(true) + self::SECONDS_TO_END * 1_000_000_000;

        while (!($this->process->hasEnded ?? true) && hrtime(true) < $end) {
            usleep(self::MICROSECONDS_BETWEEN_TWO_LOOKS);
            $this->process?->look();
        }

        ($this->process->hasEnded ?? true) ? $this->sender->sendTheRest() : $this->process?->signal(SIGKILL);
    }
}
