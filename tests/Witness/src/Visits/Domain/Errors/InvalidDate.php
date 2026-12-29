<?php

declare(strict_types=1);

namespace Witness\Visits\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidDate extends Invalid
{
    #[Override]
    protected $message = 'A day is written as 2027-01-05.';
}
