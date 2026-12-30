<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InstallmentEmpty extends Invalid
{
    #[Override]
    protected $message = 'An installment has an amount of 1 or more.';
}
