<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class InstallmentWrongAmount extends Conflict
{
    #[Override]
    protected $message = 'The amount that was paid is not the one of this installment.';
}
