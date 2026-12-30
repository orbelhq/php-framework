<?php

declare(strict_types=1);

namespace Orbel\Decimal;

use Override;
use RuntimeException;

final class InvalidDecimal extends RuntimeException
{
    #[Override]
    protected $message = 'A number is written as 12 or 1.5, with a point before its decimals.';
}
