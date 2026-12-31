<?php

declare(strict_types=1);

namespace App\Pickups\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidPhoneNumber extends Invalid
{
    #[Override]
    protected $message = 'A phone number begins with + and the number of its country.';
}
