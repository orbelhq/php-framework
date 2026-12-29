<?php

declare(strict_types=1);

namespace Orbel\Number;

use Override;
use RuntimeException;

final class InvalidNumber extends RuntimeException
{
    #[Override]
    protected $message = 'A number is written as 12 or 1.5, with a point before its decimals.';
}
