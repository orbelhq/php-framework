<?php

declare(strict_types=1);

namespace Witness\Countries\Domain\Errors;

use Orbel\Domain\Error\Missing;
use Override;

final class CountryNotFound extends Missing
{
    #[Override]
    protected $message = 'This country does not exist.';
}
