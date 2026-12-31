<?php

declare(strict_types=1);

namespace App\Pickups\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class LockerAlreadyTaken extends Conflict
{
    #[Override]
    protected $message = 'This locker is already taken.';
}
