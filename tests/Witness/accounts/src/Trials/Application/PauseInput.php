<?php

declare(strict_types=1);

namespace Accounts\Trials\Application;

use Orbel\Validation\Between;

final class PauseInput
{
    #[Between(0, 10)]
    public int $seconds;
}
