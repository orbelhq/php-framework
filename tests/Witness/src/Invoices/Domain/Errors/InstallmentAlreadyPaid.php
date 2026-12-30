<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class InstallmentAlreadyPaid extends Conflict
{
    #[Override]
    protected $message = 'This installment is already paid.';
}
