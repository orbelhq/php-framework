<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class OrderMixedCurrencies extends Invalid
{
    #[Override]
    protected $message = 'All prices of an order use one currency.';
}
