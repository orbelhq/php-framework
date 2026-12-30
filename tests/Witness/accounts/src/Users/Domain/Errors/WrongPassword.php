<?php

declare(strict_types=1);

namespace Accounts\Users\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class WrongPassword extends Invalid
{
    #[Override]
    protected $message = 'This is not the password.';
}
