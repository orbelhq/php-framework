<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidCurrency extends Invalid
{
    #[Override]
    protected $message = 'A currency has three capital letters.';
}
