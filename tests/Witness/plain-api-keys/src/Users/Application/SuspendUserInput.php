<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use Orbel\Validation\Between;

final class SuspendUserInput
{
    #[Between(0, 10)]
    public int $seconds = 0;

    public bool $isRefused = false;
}
