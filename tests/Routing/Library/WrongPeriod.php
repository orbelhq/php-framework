<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Domain\Error\Invalid;
use Override;

final class WrongPeriod extends Invalid
{
    #[Override]
    protected $message = 'A loan ends after it starts.';
}
