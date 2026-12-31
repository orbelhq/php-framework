<?php

declare(strict_types=1);

namespace App\Users\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidEmail extends Invalid
{
    #[Override]
    protected $message = 'This is not an email address.';
}
