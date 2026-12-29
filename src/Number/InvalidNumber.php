<?php

declare(strict_types=1);

namespace Orbel\Number;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidNumber extends Invalid
{
    #[Override]
    protected $message = 'A number is written as 12 or 1.5, with a point before its decimals.';
}
