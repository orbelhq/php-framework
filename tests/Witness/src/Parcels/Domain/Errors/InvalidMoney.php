<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidMoney extends Invalid
{
    #[Override]
    protected $message = 'An amount has cents, 0 at least, and three capital letters.';
}
