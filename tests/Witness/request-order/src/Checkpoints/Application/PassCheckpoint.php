<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Application\Caller;
use RequestOrder\Checkpoints\Domain\Errors\CheckpointRefused;
use RuntimeException;

final readonly class PassCheckpoint
{
    private const int LONG_WORK = 600_000;

    public function run(Caller $caller, PassCheckpointInput $input): void
    {
        Checkpoint::pass('action');

        match ($input->outcome) {
            Outcome::Done => null,
            Outcome::Refused => throw new CheckpointRefused(),
            Outcome::Failed => throw new RuntimeException('The checkpoint is broken.'),
            Outcome::Slow => usleep(self::LONG_WORK),
        };
    }
}
