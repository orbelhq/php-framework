<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Application\Caller;
use RequestOrder\Checkpoints\Domain\Errors\CheckpointRefused;
use RuntimeException;

final readonly class PassCheckpoint
{
    public function run(Caller $caller, PassCheckpointInput $input): void
    {
        Checkpoint::pass('action');

        match ($input->outcome) {
            Outcome::Done => null,
            Outcome::Refused => throw new CheckpointRefused(),
            Outcome::Failed => throw new RuntimeException('The checkpoint is broken.'),
        };
    }
}
