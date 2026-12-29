<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Action\View;

final readonly class PauseView extends View
{
    public function __construct(public int $seconds) {}
}
