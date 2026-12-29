<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class CrateLabelTaken extends Conflict
{
    #[Override]
    protected $message = 'Another crate has this label.';
}
