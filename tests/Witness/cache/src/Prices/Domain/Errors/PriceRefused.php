<?php

declare(strict_types=1);

namespace Pricing\Prices\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class PriceRefused extends Conflict
{
    #[Override]
    protected $message = 'This price is refused.';
}
