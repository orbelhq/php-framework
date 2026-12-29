<?php

declare(strict_types=1);

namespace Witness\Countries\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class CountryClosed extends Conflict
{
    #[Override]
    protected $message = 'This country is closed.';
}
