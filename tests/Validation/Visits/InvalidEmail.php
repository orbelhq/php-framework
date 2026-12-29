<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvalidEmail extends Invalid
{
    #[Override]
    protected $message = 'An e-mail address is written as ada@example.com.';
}
