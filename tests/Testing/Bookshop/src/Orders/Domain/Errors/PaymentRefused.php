<?php

declare(strict_types=1);

namespace Bookshop\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class PaymentRefused extends Conflict
{
    #[Override]
    protected $message = 'The bank refuses this payment.';
}
