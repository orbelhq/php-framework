<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class OrderEmpty extends Invalid
{
    #[Override]
    protected $message = 'An order has at least one line.';
}
