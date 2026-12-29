<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\Error\Invalid;
use Override;

final class PeriodEmpty extends Invalid
{
    #[Override]
    protected $message = 'A period ends after it starts.';
}
