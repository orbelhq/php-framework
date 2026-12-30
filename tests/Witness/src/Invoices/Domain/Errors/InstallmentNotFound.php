<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain\Errors;

use Orbel\Domain\Error\Missing;
use Override;

final class InstallmentNotFound extends Missing
{
    #[Override]
    protected $message = 'This invoice does not have this installment.';
}
