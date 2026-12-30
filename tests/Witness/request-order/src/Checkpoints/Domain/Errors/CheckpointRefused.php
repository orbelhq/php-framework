<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class CheckpointRefused extends Conflict
{
    #[Override]
    protected $message = 'This checkpoint is refused.';
}
