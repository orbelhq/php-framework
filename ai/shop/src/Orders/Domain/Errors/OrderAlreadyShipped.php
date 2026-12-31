<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class OrderAlreadyShipped extends Conflict
{
    #[Override]
    protected $message = 'The order is already shipped.';
}
