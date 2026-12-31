<?php

declare(strict_types=1);

namespace Payments\Transfers\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class EmptyTransfer extends Conflict
{
    #[Override]
    protected $message = 'A transfer moves an amount of 1 or more.';
}
