<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use Override;
use RuntimeException;

/** @internal */
final class InvalidCursor extends RuntimeException
{
    #[Override]
    protected $message = 'This cursor does not come from this list.';
}
