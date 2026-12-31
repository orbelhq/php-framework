<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class OrderProductNotForSale extends Conflict
{
    #[Override]
    protected $message = 'This product is not for sale.';
}
