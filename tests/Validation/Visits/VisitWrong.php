<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\Error\Invalid;
use Override;

final class VisitWrong extends Invalid
{
    #[Override]
    protected $message = 'This visit is wrong.';
}
