<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Missing;
use Override;

final class InstallmentNotFound extends Missing
{
    #[Override]
    protected $message = 'This installment does not exist.';
}
