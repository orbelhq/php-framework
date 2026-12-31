<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class OrderInvalidQuantity extends Invalid
{
    #[Override]
    protected $message = 'A quantity is between 1 and 100000.';
}
