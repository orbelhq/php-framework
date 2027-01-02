<?php

declare(strict_types=1);

namespace Exchange\Payments\Application;

use Orbel\Application\Caller;
use Orbel\Security\Sessions;

final readonly class SuspendTeller
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller): void
    {
        $this->sessions->endAll($caller->id);
    }
}
