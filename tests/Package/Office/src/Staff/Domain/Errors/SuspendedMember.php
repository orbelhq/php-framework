<?php

declare(strict_types=1);

namespace Office\Staff\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class SuspendedMember extends Conflict
{
    #[Override]
    protected $message = 'This member of the staff is suspended.';
}
