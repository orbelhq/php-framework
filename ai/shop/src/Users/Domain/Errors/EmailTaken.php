<?php

declare(strict_types=1);

namespace App\Users\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class EmailTaken extends Conflict
{
    #[Override]
    protected $message = 'This email already has an account.';
}
