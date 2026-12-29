<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\Error\Invalid;
use Override;

final class LabelEmpty extends Invalid
{
    #[Override]
    protected $message = 'A label has at least one letter.';
}
