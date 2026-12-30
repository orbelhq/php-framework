<?php

declare(strict_types=1);

namespace Printshop\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class NoteRefused extends Conflict
{
    #[Override]
    protected $message = 'This note is refused.';
}
