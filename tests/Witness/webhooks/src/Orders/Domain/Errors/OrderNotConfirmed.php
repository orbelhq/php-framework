<?php

declare(strict_types=1);

namespace Market\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class OrderNotConfirmed extends Conflict
{
    #[Override]
    protected $message = 'This order is not confirmed.';
}
