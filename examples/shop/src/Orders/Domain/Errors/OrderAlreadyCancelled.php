<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class OrderAlreadyCancelled extends Conflict
{
    #[Override]
    protected $message = 'The order is already cancelled.';
}
