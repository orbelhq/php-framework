<?php

declare(strict_types=1);

namespace App\Products\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class ProductInvalidPrice extends Invalid
{
    #[Override]
    protected $message = 'A price is between 0 and 10 billion, in a currency of three capital letters.';
}
