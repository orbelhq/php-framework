<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\Error\Conflict;
use Override;

final class SMSCode2Expired extends Conflict
{
    #[Override]
    protected $message = 'This code does not work any more.';
}
