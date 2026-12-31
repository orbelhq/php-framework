<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class OrderUnknownProduct extends Invalid
{
    #[Override]
    protected $message = 'This product does not exist.';
}
