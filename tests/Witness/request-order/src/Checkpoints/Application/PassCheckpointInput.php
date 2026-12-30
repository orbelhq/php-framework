<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

final class PassCheckpointInput
{
    public Outcome $outcome;

    public string $door = '';
}
