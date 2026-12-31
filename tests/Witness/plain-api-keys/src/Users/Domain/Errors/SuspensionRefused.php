<?php

declare(strict_types=1);

namespace PlainPayments\Users\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class SuspensionRefused extends Conflict
{
    #[Override]
    protected $message = 'This user keeps its access.';
}
