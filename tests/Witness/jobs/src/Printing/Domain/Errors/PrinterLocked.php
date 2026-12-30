<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class PrinterLocked extends Conflict
{
    #[Override]
    protected $message = 'The printer is locked.';
}
