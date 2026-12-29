<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\Error\Invalid;
use Override;

final class SeatsOdd extends Invalid
{
    #[Override]
    protected $message = 'Seats go by two.';
}
