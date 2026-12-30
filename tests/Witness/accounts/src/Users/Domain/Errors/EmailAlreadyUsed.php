<?php

declare(strict_types=1);

namespace Accounts\Users\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class EmailAlreadyUsed extends Conflict
{
    #[Override]
    protected $message = 'This email is already used.';
}
